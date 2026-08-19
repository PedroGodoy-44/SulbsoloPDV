<?php

namespace App\Console\Commands;

use App\Models\ExternalProductMapping;
use App\Services\MaisDeliveryClient;
use Illuminate\Console\Command;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;
use RuntimeException;
use Throwable;

final class SulBsoloSyncMaisDeliveryProductionStock extends Command
{
    private const MAX_PRODUCT_BATCH_SIZE = 500;

    protected $signature = 'sulbsolo:mais-delivery:sync-production-stock
        {product? : ID, SKU ou "all" para todos os produtos mapeados}
        {--execute : Envia e verifica os saldos na produção}
        {--scheduled : Execução automática sem confirmação interativa}';

    protected $description = 'Compara e envia em lote o estoque das unidades-base para a produção';

    public function handle( MaisDeliveryClient $client ): int
    {
        try {
            $this->assertProductionEnabled();
            $this->assertScheduledExecutionIsAllowed();

            $reference = trim( (string) ( $this->argument( 'product' ) ?? 'all' ) );
            $products = $this->catalogRows( $reference );

            if ( $products->isEmpty() ) {
                throw new RuntimeException(
                    $reference === '' || $reference === 'all'
                        ? 'Nenhum produto com estoque foi encontrado.'
                        : 'Produto local não encontrado.'
                );
            }

            if ( $products->count() > self::MAX_PRODUCT_BATCH_SIZE ) {
                throw new RuntimeException(
                    'O Mais Delivery aceita no máximo 500 produtos por lote.'
                );
            }

            $this->validateProducts( $products );

            $rows = $products
                ->map( fn ( object $product ): array => [
                    $product->id,
                    $product->sku,
                    $product->name,
                    $product->unit_identifier,
                    $product->external_id,
                    $this->formatQuantity( (float) $product->quantity ),
                    $this->option( 'execute' ) ? 'ENVIAR' : 'DRY-RUN',
                ] )
                ->all();

            if ( ! $this->option( 'scheduled' ) ) {
                $this->table(
                    ['ID', 'SKU', 'Produto', 'Unidade', 'idCardapio', 'Saldo', 'Ação'],
                    $rows
                );
            }

            $this->info( sprintf(
                'Estoque preparado: %d produtos mapeados para produção.',
                $products->count()
            ) );

            if ( ! $this->option( 'execute' ) ) {
                $this->warn(
                    'DRY-RUN: nenhuma chamada ao Mais Delivery foi realizada.'
                );
                $this->line(
                    'Use --execute somente após revisar os saldos acima.'
                );

                return self::SUCCESS;
            }

            if (
                ! $this->option( 'scheduled' )
                && ! $this->confirm( sprintf(
                    'Enviar e verificar o estoque de %d produtos na produção?',
                    $products->count()
                ) )
            ) {
                $this->warn(
                    'Operação cancelada. Nenhum estoque foi alterado.'
                );

                return self::SUCCESS;
            }

            $client->updateProductionStock(
                $products
                    ->map( fn ( object $product ): array => [
                        'idCardapio' => $product->external_id,
                        'quantidade' => $this->formatQuantity(
                            (float) $product->quantity
                        ),
                    ] )
                    ->values()
                    ->all()
            );

            $externalProducts = $this->externalProductsById(
                $client->listProductionProducts()
            );

            $verificationErrors = [];

            foreach ( $products as $product ) {
                $externalId = (string) $product->external_id;
                $matches = $externalProducts->get( $externalId, collect() );

                if ( $matches->count() !== 1 ) {
                    $verificationErrors[] = sprintf(
                        '%s: idCardapio %s apareceu %d vezes',
                        $product->sku,
                        $externalId,
                        $matches->count()
                    );

                    continue;
                }

                $externalStock = $matches->first()['qtEstoque'] ?? null;

                if ( ! is_numeric( $externalStock ) ) {
                    $verificationErrors[] = sprintf(
                        '%s: estoque externo inválido',
                        $product->sku
                    );

                    continue;
                }

                if (
                    abs(
                        (float) $externalStock
                        - (float) $product->quantity
                    ) > 0.00001
                ) {
                    $verificationErrors[] = sprintf(
                        '%s: externo %s, local %s',
                        $product->sku,
                        (string) $externalStock,
                        $this->formatQuantity(
                            (float) $product->quantity
                        )
                    );
                }
            }

            if ( $verificationErrors !== [] ) {
                throw new RuntimeException(
                    "A verificação encontrou divergências:\n- "
                    . implode( "\n- ", $verificationErrors )
                );
            }

            DB::transaction( function () use (
                $products,
                $externalProducts
            ): void {
                foreach ( $products as $product ) {
                    $mapping = ExternalProductMapping::query()
                        ->findOrFail( $product->mapping_id );
                    $external = $externalProducts
                        ->get( (string) $product->external_id )
                        ->first();

                    $mapping->metadata = [
                        ...(array) $mapping->metadata,
                        'production' => true,
                        'last_stock' => $this->formatQuantity(
                            (float) $product->quantity
                        ),
                        'last_external_stock' => (string) $external['qtEstoque'],
                        'stock_unit' => (string) $product->unit_identifier,
                        'stock_verified' => true,
                    ];
                    $mapping->last_synced_at = now();
                    $mapping->save();
                }
            } );

            $this->info( sprintf(
                'Estoque confirmado na produção para %d produtos.',
                $products->count()
            ) );

            return self::SUCCESS;
        } catch ( Throwable $exception ) {
            $this->error( $exception->getMessage() );

            if ( $this->option( 'execute' ) ) {
                $this->warn(
                    'Não repita imediatamente com --execute. Consulte primeiro o cardápio de produção.'
                );
            }

            return self::FAILURE;
        }
    }

    private function assertProductionEnabled(): void
    {
        if ( ! (bool) config(
            'services.mais_delivery.production_enabled',
            false
        ) ) {
            throw new LogicException(
                'A sincronização de produção não foi habilitada explicitamente.'
            );
        }
    }

    private function assertScheduledExecutionIsAllowed(): void
    {
        if ( ! $this->option( 'scheduled' ) ) {
            return;
        }

        if ( ! $this->option( 'execute' ) ) {
            throw new LogicException(
                'A opção --scheduled exige também a opção --execute.'
            );
        }

        if ( ! (bool) config(
            'services.mais_delivery.production_stock_sync_enabled',
            false
        ) ) {
            throw new LogicException(
                'A sincronização automática de estoque em produção não foi habilitada.'
            );
        }
    }

    private function catalogRows( string $reference ): Collection
    {
        $query = DB::table( 'nexopos_products as products' )
            ->join(
                'nexopos_products_unit_quantities as quantities',
                'quantities.product_id',
                '=',
                'products.id'
            )
            ->join(
                'nexopos_units as units',
                'units.id',
                '=',
                'quantities.unit_id'
            )
            ->leftJoin(
                'external_product_mappings as mappings',
                function ( JoinClause $join ): void {
                    $join->on(
                        'mappings.product_id',
                        '=',
                        'products.id'
                    )
                        ->where(
                            'mappings.channel',
                            ExternalProductMapping::CHANNEL_MAIS_DELIVERY
                        )
                        ->where(
                            'mappings.environment',
                            ExternalProductMapping::ENVIRONMENT_PRODUCTION
                        );
                }
            )
            ->where( 'products.stock_management', 'enabled' )
            ->where( 'units.base_unit', true )
            ->select( [
                'products.id',
                'products.name',
                'products.sku',
                'quantities.quantity',
                'quantities.is_weighable',
                'units.identifier as unit_identifier',
                'mappings.id as mapping_id',
                'mappings.external_id',
            ] )
            ->orderBy( 'products.id' );

        if ( $reference !== '' && $reference !== 'all' ) {
            $query->where( function ( $query ) use ( $reference ): void {
                $query->where( 'products.sku', $reference );

                if ( ctype_digit( $reference ) ) {
                    $query->orWhere( 'products.id', (int) $reference );
                }
            } );
        }

        return $query
            ->limit( self::MAX_PRODUCT_BATCH_SIZE + 1 )
            ->get();
    }

    private function validateProducts( Collection $products ): void
    {
        $errors = [];

        foreach ( $products->groupBy( 'id' ) as $productRows ) {
            if ( $productRows->count() !== 1 ) {
                $product = $productRows->first();
                $errors[] = sprintf(
                    '%s: deve possuir exatamente uma unidade-base',
                    $product->sku
                );
            }
        }

        foreach ( $products as $product ) {
            $quantity = (float) $product->quantity;

            if (
                $product->mapping_id === null
                || trim( (string) $product->external_id ) === ''
            ) {
                $errors[] = sprintf(
                    '%s: não possui mapeamento de produção',
                    $product->sku
                );
            }

            if ( ! is_finite( $quantity ) || $quantity < 0 ) {
                $errors[] = sprintf(
                    '%s: saldo inválido',
                    $product->sku
                );
            }

            if (
                ! $product->is_weighable
                && floor( $quantity ) !== $quantity
            ) {
                $errors[] = sprintf(
                    '%s: produto não pesável com saldo fracionado',
                    $product->sku
                );
            }
        }

        if ( $errors !== [] ) {
            throw new RuntimeException(
                "Não foi possível preparar o estoque:\n- "
                . implode( "\n- ", array_unique( $errors ) )
            );
        }
    }

    /**
     * @param  array<string, mixed>|list<mixed>                          $response
     * @return Collection<string, Collection<int, array<string, mixed>>>
     */
    private function externalProductsById( array $response ): Collection
    {
        $products = isset( $response['produtos'] )
            && is_array( $response['produtos'] )
                ? $response['produtos']
                : $response;

        return collect( $products )
            ->filter(
                static fn ( mixed $product ): bool => is_array( $product )
                    && trim(
                        (string) ( $product['idCardapio'] ?? '' )
                    ) !== ''
            )
            ->groupBy(
                static fn ( array $product ): string => (string) $product['idCardapio']
            );
    }

    private function formatQuantity( float $quantity ): string
    {
        $formatted = rtrim(
            rtrim( number_format( $quantity, 5, '.', '' ), '0' ),
            '.'
        );

        return $formatted === '' ? '0' : $formatted;
    }
}
