<?php

namespace App\Console\Commands;

use App\Models\ExternalProductMapping;
use App\Models\Product;
use App\Models\ProductUnitQuantity;
use App\Models\Unit;
use App\Services\MaisDeliveryClient;
use Illuminate\Console\Command;
use RuntimeException;
use Throwable;

final class SulBsoloSyncMaisDeliveryStock extends Command
{
    protected $signature = 'sulbsolo:mais-delivery:sync-stock
        {product : ID ou SKU do produto local}
        {--execute : Envia o saldo da unidade-base para o sandbox}';

    protected $description = 'Compara e envia o estoque da unidade-base para um produto mapeado no sandbox';

    public function handle( MaisDeliveryClient $client ): int
    {
        try {
            $product = $this->findLocalProduct(
                (string) $this->argument( 'product' )
            );

            if ( ! $product instanceof Product ) {
                throw new RuntimeException( 'Produto local não encontrado.' );
            }

            if ( $product->stock_management !== Product::STOCK_MANAGEMENT_ENABLED ) {
                throw new RuntimeException(
                    'O produto não possui gerenciamento de estoque habilitado.'
                );
            }

            $mapping = ExternalProductMapping::query()
                ->where( 'channel', 'mais_delivery' )
                ->where( 'environment', 'sandbox' )
                ->where( 'product_id', $product->id )
                ->first();

            if ( ! $mapping instanceof ExternalProductMapping ) {
                throw new RuntimeException(
                    'O produto ainda não possui mapeamento com o Mais Delivery.'
                );
            }

            $baseUnits = Unit::query()
                ->where( 'group_id', $product->unit_group )
                ->where( 'base_unit', true )
                ->get();

            if ( $baseUnits->count() !== 1 ) {
                throw new RuntimeException(
                    'O grupo do produto deve possuir exatamente uma unidade-base.'
                );
            }

            $baseUnit = $baseUnits->first();

            $unitQuantity = ProductUnitQuantity::query()
                ->where( 'product_id', $product->id )
                ->where( 'unit_id', $baseUnit->id )
                ->first();

            if ( ! $unitQuantity instanceof ProductUnitQuantity ) {
                throw new RuntimeException(
                    'Não existe saldo cadastrado para a unidade-base do produto.'
                );
            }

            $quantity = (float) $unitQuantity->quantity;

            if ( ! is_finite( $quantity ) || $quantity < 0 ) {
                throw new RuntimeException(
                    'O saldo da unidade-base é inválido.'
                );
            }

            if ( ! $unitQuantity->is_weighable && floor( $quantity ) !== $quantity ) {
                throw new RuntimeException(
                    'Um produto não pesável não pode possuir estoque fracionado.'
                );
            }

            $formattedQuantity = $this->formatQuantity( $quantity );

            $this->table(
                ['Produto', 'SKU', 'Unidade-base', 'idCardapio', 'Saldo', 'Ação'],
                [[
                    $product->name,
                    $product->sku,
                    $baseUnit->identifier,
                    $mapping->external_id,
                    $formattedQuantity,
                    $this->option( 'execute' ) ? 'ENVIAR' : 'DRY-RUN',
                ]]
            );

            if ( ! $this->option( 'execute' ) ) {
                $this->warn( 'DRY-RUN: nenhuma chamada de escrita foi realizada.' );
                $this->line( sprintf(
                    'Para enviar, execute: php artisan sulbsolo:mais-delivery:sync-stock %s --execute',
                    $product->id
                ) );

                return self::SUCCESS;
            }

            if ( ! $this->confirm( sprintf(
                'Enviar o estoque %s do produto %s para o idCardapio %s?',
                $formattedQuantity,
                $product->sku,
                $mapping->external_id
            ) ) ) {
                $this->warn( 'Operação cancelada. Nenhum estoque foi alterado.' );

                return self::SUCCESS;
            }

            $client->updateStock( [[
                'idCardapio' => $mapping->external_id,
                'quantidade' => $formattedQuantity,
            ]] );

            $externalProduct = $this->findExternalProduct(
                $client->listProducts(),
                (string) $mapping->external_id
            );

            if ( $externalProduct === null ) {
                throw new RuntimeException(
                    'O produto não foi encontrado na verificação após o envio.'
                );
            }

            $externalStock = $externalProduct['qtEstoque'] ?? null;

            if ( ! is_numeric( $externalStock ) ) {
                throw new RuntimeException(
                    'A verificação retornou um estoque externo inválido.'
                );
            }

            if ( abs( (float) $externalStock - $quantity ) > 0.00001 ) {
                throw new RuntimeException( sprintf(
                    'O estoque externo verificado (%s) difere do saldo local (%s).',
                    (string) $externalStock,
                    $formattedQuantity
                ) );
            }

            $mapping->metadata = [
                ...(array) $mapping->metadata,
                'last_stock' => $formattedQuantity,
                'last_external_stock' => (string) $externalStock,
                'stock_unit' => (string) $baseUnit->identifier,
                'stock_verified' => true,
            ];
            $mapping->last_synced_at = now();
            $mapping->save();

            $this->info( sprintf(
                'Estoque confirmado no sandbox: idCardapio %s = %s.',
                $mapping->external_id,
                $formattedQuantity
            ) );

            return self::SUCCESS;
        } catch ( Throwable $exception ) {
            $this->error( $exception->getMessage() );

            if ( $this->option( 'execute' ) ) {
                $this->warn(
                    'Não repita imediatamente com --execute. Primeiro consulte o produto no sandbox.'
                );
            }

            return self::FAILURE;
        }
    }

    private function findLocalProduct( string $reference ): ?Product
    {
        if ( ctype_digit( $reference ) ) {
            $product = Product::query()->find( (int) $reference );

            if ( $product instanceof Product ) {
                return $product;
            }
        }

        return Product::query()
            ->where( 'sku', $reference )
            ->first();
    }

    /**
     * @param  array<string, mixed>|list<mixed> $response
     * @return array<string, mixed>|null
     */
    private function findExternalProduct(
        array $response,
        string $externalId
    ): ?array {
        $products = isset( $response['produtos'] )
            && is_array( $response['produtos'] )
                ? $response['produtos']
                : $response;

        $matches = array_values( array_filter(
            $products,
            static fn ( mixed $product ): bool => is_array( $product )
                && (string) ( $product['idCardapio'] ?? '' ) === $externalId
        ) );

        if ( count( $matches ) > 1 ) {
            throw new RuntimeException(
                'A verificação encontrou o idCardapio mais de uma vez.'
            );
        }

        return $matches[0] ?? null;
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

