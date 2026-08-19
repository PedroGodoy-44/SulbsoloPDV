<?php

namespace App\Console\Commands;

use App\Models\ExternalProductMapping;
use App\Services\MaisDeliveryClient;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use RuntimeException;
use Throwable;

final class SulBsoloPublishMaisDeliverySandboxCatalog extends Command
{
    private const MAX_PRODUCT_BATCH_SIZE = 500;

    protected $signature = 'sulbsolo:mais-delivery:publish-sandbox-catalog
        {--limit=500 : Quantidade máxima de produtos permitida}
        {--execute : Autoriza o cadastro dos produtos ausentes no sandbox}
        {--reconcile : Apenas localiza e mapeia produtos já existentes, sem cadastrar}';

    protected $description = 'Publica em lote o catálogo inativo no sandbox e persiste os idCardapio';

    public function handle( MaisDeliveryClient $client ): int
    {
        try {
            $this->assertSandbox();

            if ( $this->option( 'execute' ) && $this->option( 'reconcile' ) ) {
                throw new RuntimeException(
                    'Use apenas uma das opções: --execute ou --reconcile.'
                );
            }

            $limit = $this->validatedLimit();
            $products = $this->catalogRows( $limit );

            if ( $products->isEmpty() ) {
                throw new RuntimeException(
                    'Nenhum produto com gerenciamento de estoque e unidade-base foi encontrado.'
                );
            }

            if ( $products->count() > $limit ) {
                throw new RuntimeException( sprintf(
                    'Foram encontrados mais de %d produtos. Nenhum lote foi preparado.',
                    $limit
                ) );
            }

            $this->validateCatalog( $products );

            $mappedProductIds = ExternalProductMapping::query()
                ->where( 'channel', ExternalProductMapping::CHANNEL_MAIS_DELIVERY )
                ->where( 'environment', ExternalProductMapping::ENVIRONMENT_SANDBOX )
                ->pluck( 'product_id' )
                ->mapWithKeys(
                    static fn ( mixed $productId ): array => [(int) $productId => true]
                )
                ->all();

            $pending = $products
                ->reject(
                    static fn ( object $product ): bool => isset(
                        $mappedProductIds[(int) $product->id]
                    )
                )
                ->values();

            $this->info( sprintf(
                'Catálogo válido: %d produtos, %d já mapeados e %d pendentes.',
                $products->count(),
                $products->count() - $pending->count(),
                $pending->count()
            ) );

            if ( $pending->isEmpty() ) {
                $this->info(
                    'Todos os produtos já estão mapeados no sandbox.'
                );

                return self::SUCCESS;
            }

            if (
                ! $this->option( 'execute' )
                && ! $this->option( 'reconcile' )
            ) {
                $this->warn(
                    'DRY-RUN: nenhuma chamada ao Mais Delivery foi realizada.'
                );
                $this->line(
                    'Use --execute para cadastrar ausentes ou --reconcile para apenas mapear os que já existem.'
                );

                return self::SUCCESS;
            }

            $mode = $this->option( 'execute' )
                ? 'Cadastrar e mapear'
                : 'Localizar e mapear';

            if ( ! $this->confirm( sprintf(
                '%s %d produtos no sandbox?',
                $mode,
                $pending->count()
            ) ) ) {
                $this->warn(
                    'Operação cancelada. Nenhuma chamada de escrita foi realizada.'
                );

                return self::SUCCESS;
            }

            [$resolved, $missing] = $this->resolveProducts(
                $pending,
                $client->listProducts()
            );

            if ( $this->option( 'reconcile' ) ) {
                $mapped = $this->persistMappings( $resolved );

                $this->info( sprintf(
                    'Reconciliação concluída: %d produtos mapeados e %d ainda ausentes.',
                    $mapped,
                    $missing->count()
                ) );

                return $missing->isEmpty()
                    ? self::SUCCESS
                    : self::FAILURE;
            }

            $createdCount = $missing->count();

            if ( $missing->isNotEmpty() ) {
                $this->warn( sprintf(
                    'Será enviado um lote com %d produtos inativos, usando categoria, preço e estoque reais do PDV.',
                    $createdCount
                ) );

                $client->createProducts(
                    $missing
                        ->map(
                            fn ( object $product ): array => $this->catalogProduct(
                                $product
                            )
                        )
                        ->values()
                        ->all()
                );

                $this->info(
                    'A solicitação de cadastro em lote foi aceita pelo Mais Delivery.'
                );

                [$newlyResolved, $stillMissing] = $this->pollCreatedProducts(
                    $client,
                    $missing
                );

                $resolved = $resolved->merge( $newlyResolved );
                $missing = $stillMissing;
            }

            $mapped = $this->persistMappings( $resolved );

            $this->info( sprintf(
                'Publicação processada: %d cadastros solicitados e %d produtos mapeados.',
                $createdCount,
                $mapped
            ) );

            if ( $missing->isNotEmpty() ) {
                $this->warn( sprintf(
                    '%d produtos ainda não apareceram na listagem do sandbox.',
                    $missing->count()
                ) );
                $this->warn(
                    'Não repita com --execute. Aguarde e use --reconcile para concluir os mapeamentos.'
                );

                return self::FAILURE;
            }

            return self::SUCCESS;
        } catch ( Throwable $exception ) {
            $this->error( $exception->getMessage() );

            if ( $this->option( 'execute' ) ) {
                $this->warn(
                    'Em caso de resposta incerta da API, não repita com --execute. Use --reconcile.'
                );
            }

            return self::FAILURE;
        }
    }

    private function assertSandbox(): void
    {
        if ( ! (bool) config( 'services.mais_delivery.sandbox', true ) ) {
            throw new LogicException(
                'A publicação em lote desta etapa está restrita ao sandbox.'
            );
        }
    }

    private function validatedLimit(): int
    {
        $limit = filter_var(
            $this->option( 'limit' ),
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => self::MAX_PRODUCT_BATCH_SIZE]]
        );

        if ( $limit === false ) {
            throw new RuntimeException(
                'A opção --limit deve ser um número entre 1 e 500.'
            );
        }

        return $limit;
    }

    private function catalogRows( int $limit ): Collection
    {
        return DB::table( 'nexopos_products as products' )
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
                'nexopos_products_categories as categories',
                'categories.id',
                '=',
                'products.category_id'
            )
            ->where( 'products.stock_management', 'enabled' )
            ->where( 'units.base_unit', true )
            ->select( [
                'products.id',
                'products.name',
                'products.sku',
                'products.status',
                'products.description',
                'categories.name as category',
                'quantities.quantity',
                'quantities.is_weighable',
                'quantities.sale_price_gross',
            ] )
            ->orderBy( 'products.id' )
            ->limit( $limit + 1 )
            ->get();
    }

    private function validateCatalog( Collection $products ): void
    {
        $duplicateNames = $products
            ->groupBy(
                fn ( object $product ): string => $this->externalName( $product )
            )
            ->filter(
                static fn ( mixed $matches ): bool => count( $matches ) > 1
            )
            ->keys()
            ->all();

        $errors = [];

        foreach ( $products as $product ) {
            $issues = [];
            $name = trim( (string) $product->name );
            $sku = trim( (string) $product->sku );
            $category = trim( (string) $product->category );
            $price = (float) $product->sale_price_gross;
            $quantity = (float) $product->quantity;

            if ( $name === '' ) {
                $issues[] = 'nome vazio';
            }

            if ( $sku === '' ) {
                $issues[] = 'SKU vazio';
            }

            if ( $product->status !== 'available' ) {
                $issues[] = 'produto indisponível no PDV';
            }

            if ( $category === '' ) {
                $issues[] = 'categoria vazia';
            }

            if ( ! is_finite( $price ) || $price <= 0 ) {
                $issues[] = 'preço bruto inválido';
            }

            if ( ! is_finite( $quantity ) || $quantity < 0 ) {
                $issues[] = 'estoque inválido';
            }

            if ( ! $product->is_weighable && floor( $quantity ) !== $quantity ) {
                $issues[] = 'estoque fracionado em produto não pesável';
            }

            if ( in_array( $this->externalName( $product ), $duplicateNames, true ) ) {
                $issues[] = 'nome externo duplicado';
            }

            if ( $issues !== [] ) {
                $errors[] = sprintf(
                    '%s: %s',
                    $sku !== '' ? $sku : 'produto ' . $product->id,
                    implode( '; ', $issues )
                );
            }
        }

        if ( $errors !== [] ) {
            throw new RuntimeException(
                "O catálogo contém produtos inválidos:\n- "
                . implode( "\n- ", $errors )
            );
        }
    }

    /**
     * @param  array<string, mixed>|list<mixed>                                                                              $response
     * @return array{0: Collection<int, array{product: object, external: array<string, mixed>}>, 1: Collection<int, object>}
     */
    private function resolveProducts(
        Collection $products,
        array $response
    ): array {
        $externalProducts = $this->externalProducts( $response );
        $resolved = collect();
        $missing = collect();

        foreach ( $products as $product ) {
            $externalName = $this->externalName( $product );
            $matches = $externalProducts
                ->filter(
                    static fn ( array $external ): bool => (
                        $external['dsNome'] ?? null
                    ) === $externalName
                )
                ->values();

            if ( $matches->count() > 1 ) {
                throw new RuntimeException( sprintf(
                    'Foram encontrados %d produtos com o nome %s. A publicação foi interrompida.',
                    $matches->count(),
                    $externalName
                ) );
            }

            if ( $matches->count() === 1 ) {
                $resolved->push( [
                    'product' => $product,
                    'external' => $matches->first(),
                ] );

                continue;
            }

            $missing->push( $product );
        }

        return [$resolved, $missing];
    }

    /**
     * @param  array<string, mixed>|list<mixed>      $response
     * @return Collection<int, array<string, mixed>>
     */
    private function externalProducts( array $response ): Collection
    {
        $products = isset( $response['produtos'] )
            && is_array( $response['produtos'] )
                ? $response['produtos']
                : $response;

        return collect( $products )
            ->filter(
                static fn ( mixed $product ): bool => is_array( $product )
            )
            ->values();
    }

    /**
     * @return array{0: Collection<int, array{product: object, external: array<string, mixed>}>, 1: Collection<int, object>}
     */
    private function pollCreatedProducts(
        MaisDeliveryClient $client,
        Collection $products
    ): array {
        $resolved = collect();
        $missing = $products;

        for ( $attempt = 1; $attempt <= 5; $attempt++ ) {
            [$attemptResolved, $attemptMissing] = $this->resolveProducts(
                $missing,
                $client->listProducts()
            );

            $resolved = $resolved->merge( $attemptResolved );
            $missing = $attemptMissing;

            if ( $missing->isEmpty() ) {
                break;
            }

            if ( $attempt < 5 ) {
                usleep( 500000 );
            }
        }

        return [$resolved, $missing];
    }

    /**
     * @param Collection<int, array{product: object, external: array<string, mixed>}> $resolved
     */
    private function persistMappings( Collection $resolved ): int
    {
        if ( $resolved->isEmpty() ) {
            return 0;
        }

        return DB::transaction( function () use ( $resolved ): int {
            $mapped = 0;

            foreach ( $resolved as $match ) {
                $product = $match['product'];
                $external = $match['external'];
                $externalId = trim(
                    (string) ( $external['idCardapio'] ?? '' )
                );

                if ( $externalId === '' || ! ctype_digit( $externalId ) ) {
                    throw new RuntimeException( sprintf(
                        'O produto %s não possui idCardapio válido.',
                        $this->externalName( $product )
                    ) );
                }

                $existing = ExternalProductMapping::query()
                    ->where( 'channel', ExternalProductMapping::CHANNEL_MAIS_DELIVERY )
                    ->where( 'environment', ExternalProductMapping::ENVIRONMENT_SANDBOX )
                    ->where( 'product_id', $product->id )
                    ->first();

                if ( $existing instanceof ExternalProductMapping ) {
                    continue;
                }

                $conflict = ExternalProductMapping::query()
                    ->where( 'channel', ExternalProductMapping::CHANNEL_MAIS_DELIVERY )
                    ->where( 'environment', ExternalProductMapping::ENVIRONMENT_SANDBOX )
                    ->where( 'external_id', $externalId )
                    ->first();

                if ( $conflict instanceof ExternalProductMapping ) {
                    throw new RuntimeException( sprintf(
                        'O idCardapio %s já está vinculado ao produto local %s.',
                        $externalId,
                        $conflict->product_id
                    ) );
                }

                $catalogProduct = $this->catalogProduct( $product );

                ExternalProductMapping::query()->create( [
                    'product_id' => $product->id,
                    'channel' => ExternalProductMapping::CHANNEL_MAIS_DELIVERY,
                    'environment' => ExternalProductMapping::ENVIRONMENT_SANDBOX,
                    'external_id' => $externalId,
                    'external_sku' => $product->sku,
                    'metadata' => [
                        'sandbox' => true,
                        'external_name' => $catalogProduct['dsNome'],
                        'matched_by' => 'exact_name',
                        'category' => $catalogProduct['dsCategoria'],
                        'last_price' => $catalogProduct['vlItem'],
                        'last_stock' => $catalogProduct['qtEstoque'],
                    ],
                ] );

                $mapped++;
            }

            return $mapped;
        } );
    }

    /**
     * @return array{
     *     dsNome: string,
     *     dsCategoria: string,
     *     dsDescricao: string,
     *     vlItem: string,
     *     qtEstoque: string,
     *     flgAtivo: string
     * }
     */
    private function catalogProduct( object $product ): array
    {
        return [
            'dsNome' => $this->externalName( $product ),
            'dsCategoria' => trim( (string) $product->category ),
            'dsDescricao' => trim( (string) $product->description )
                ?: trim( (string) $product->name ),
            'vlItem' => number_format(
                (float) $product->sale_price_gross,
                2,
                ',',
                ''
            ),
            'qtEstoque' => $this->formatQuantity(
                (float) $product->quantity
            ),
            'flgAtivo' => '0',
        ];
    }

    private function externalName( object $product ): string
    {
        $identifier = Str::upper(
            Str::slug( (string) $product->sku, '-' )
        );

        if ( $identifier === '' ) {
            $identifier = 'PRODUCT-' . $product->id;
        }

        return 'SB-SANDBOX-' . $identifier;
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
