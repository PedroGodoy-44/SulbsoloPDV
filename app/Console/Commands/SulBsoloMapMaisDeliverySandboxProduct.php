<?php

namespace App\Console\Commands;

use App\Models\ExternalProductMapping;
use App\Models\Product;
use App\Services\MaisDeliveryClient;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

final class SulBsoloMapMaisDeliverySandboxProduct extends Command
{
    protected $signature = 'sulbsolo:mais-delivery:map-sandbox-product
        {product : ID ou SKU do produto local}
        {--create : Autoriza o cadastro de um produto inativo no sandbox}';

    protected $description = 'Localiza ou cadastra um produto inativo no sandbox e persiste seu idCardapio';

    public function handle( MaisDeliveryClient $client ): int
    {
        try {
            $product = $this->findLocalProduct(
                (string) $this->argument( 'product' )
            );

            if ( ! $product instanceof Product ) {
                $this->error( 'Produto local não encontrado.' );

                return self::FAILURE;
            }

            $mapping = ExternalProductMapping::query()
                ->where( 'channel', 'mais_delivery' )
                ->where( 'environment', 'sandbox' )
                ->where( 'product_id', $product->id )
                ->first();

            if ( $mapping instanceof ExternalProductMapping ) {
                $this->info( sprintf(
                    'O produto %s já está mapeado para o idCardapio %s.',
                    $product->sku,
                    $mapping->external_id
                ) );

                return self::SUCCESS;
            }

            $product->load( [
                'category',
                'unit_quantities.unit',
            ] );
            $catalogProduct = $this->catalogProduct( $product );

            $externalName = $this->externalName( $product );

            $matches = $this->findMatches(
                $client->listProducts(),
                $externalName
            );

            if ( count( $matches ) > 1 ) {
                throw new RuntimeException( sprintf(
                    'Foram encontrados %d produtos com o nome %s. O mapeamento automático foi interrompido.',
                    count( $matches ),
                    $externalName
                ) );
            }

            if ( count( $matches ) === 1 ) {
                return $this->persistMapping(
                    $product,
                    $matches[0],
                    $externalName,
                    $catalogProduct
                );
            }

            if ( ! $this->option( 'create' ) ) {
                $this->warn( sprintf(
                    'Nenhum produto chamado %s foi encontrado no sandbox.',
                    $externalName
                ) );

                $this->line( sprintf(
                    'Para autorizar um único cadastro inativo, execute: php artisan sulbsolo:mais-delivery:map-sandbox-product %s --create',
                    $product->id
                ) );

                return self::FAILURE;
            }

            if ( ! $this->confirm( sprintf(
                'Cadastrar no sandbox o produto inativo "%s"?',
                $externalName
            ) ) ) {
                $this->warn( 'Operação cancelada. Nenhum produto foi criado.' );

                return self::SUCCESS;
            }

            $this->warn(
                'Será enviado um único cadastro inativo com categoria, preço e estoque reais do PDV.'
            );

            $client->createProducts( [
                $catalogProduct,
            ] );

            $this->info(
                'A solicitação de cadastro foi aceita pelo Mais Delivery.'
            );

            $matches = $this->findMatches(
                $client->listProducts(),
                $externalName
            );

            if ( count( $matches ) !== 1 ) {
                $this->warn(
                    'O produto ainda não apareceu uma única vez na listagem.'
                );

                $this->warn(
                    'Não execute novamente com --create. Aguarde e execute o mesmo comando sem --create para apenas localizar e mapear.'
                );

                return self::FAILURE;
            }

            return $this->persistMapping(
                $product,
                $matches[0],
                $externalName,
                $catalogProduct
            );
        } catch ( Throwable $exception ) {
            $this->error( $exception->getMessage() );

            if ( $this->option( 'create' ) ) {
                $this->warn(
                    'Como não existe idempotência documentada, não repita imediatamente com --create.'
                );

                $this->warn(
                    'Execute primeiro o comando sem --create para procurar o produto.'
                );
            }

            return self::FAILURE;
        }
    }

    private function findLocalProduct(
        string $reference
    ): ?Product {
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

    private function externalName( Product $product ): string
    {
        $identifier = Str::upper(
            Str::slug( (string) $product->sku, '-' )
        );

        if ( $identifier === '' ) {
            $identifier = 'PRODUCT-' . $product->id;
        }

        return 'SB-SANDBOX-' . $identifier;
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
    private function catalogProduct( Product $product ): array
    {
        $category = trim( (string) $product->category?->name );
        $unitQuantity = $product->unit_quantities->first(
            static fn ( $quantity ): bool => (bool) $quantity->unit?->base_unit
        );

        if ( $category === '' ) {
            throw new RuntimeException(
                'O produto local precisa ter uma categoria antes do envio.'
            );
        }

        if ( ! $unitQuantity ) {
            throw new RuntimeException(
                'O produto local precisa ter uma unidade-base antes do envio.'
            );
        }

        $price = (float) $unitQuantity->sale_price_gross;
        $quantity = (float) $unitQuantity->quantity;

        if ( ! is_finite( $price ) || $price <= 0 ) {
            throw new RuntimeException(
                'O produto local precisa ter preço de venda positivo.'
            );
        }

        if ( ! is_finite( $quantity ) || $quantity < 0 ) {
            throw new RuntimeException(
                'O produto local possui estoque inválido.'
            );
        }

        return [
            'dsNome' => $this->externalName( $product ),
            'dsCategoria' => $category,
            'dsDescricao' => trim( (string) $product->description )
                ?: (string) $product->name,
            'vlItem' => number_format( $price, 2, ',', '' ),
            'qtEstoque' => $this->formatQuantity( $quantity ),
            'flgAtivo' => '0',
        ];
    }

    private function formatQuantity( float $quantity ): string
    {
        $formatted = rtrim(
            rtrim( number_format( $quantity, 5, '.', '' ), '0' ),
            '.'
        );

        return $formatted === '' ? '0' : $formatted;
    }

    /**
     * @param  array<string, mixed>|list<mixed> $response
     * @return list<array<string, mixed>>
     */
    private function findMatches(
        array $response,
        string $externalName
    ): array {
        $products = isset( $response['produtos'] )
            && is_array( $response['produtos'] )
                ? $response['produtos']
                : $response;

        return array_values( array_filter(
            $products,
            static fn ( mixed $product ): bool => is_array( $product )
                && ( $product['dsNome'] ?? null ) === $externalName
        ) );
    }

    /**
     * @param array<string, mixed> $externalProduct
     */
    private function persistMapping(
        Product $product,
        array $externalProduct,
        string $externalName,
        array $catalogProduct
    ): int {
        $externalId = trim(
            (string) ( $externalProduct['idCardapio'] ?? '' )
        );

        if ( $externalId === '' ) {
            throw new RuntimeException(
                'O produto encontrado não possui idCardapio.'
            );
        }

        $conflict = ExternalProductMapping::query()
            ->where( 'channel', 'mais_delivery' )
            ->where( 'environment', 'sandbox' )
            ->where( 'external_id', $externalId )
            ->first();

        if (
            $conflict instanceof ExternalProductMapping
            && $conflict->product_id !== $product->id
        ) {
            throw new RuntimeException( sprintf(
                'O idCardapio %s já está vinculado ao produto local %s.',
                $externalId,
                $conflict->product_id
            ) );
        }

        $mapping = ExternalProductMapping::query()->create( [
            'product_id' => $product->id,
            'channel' => 'mais_delivery',
            'environment' => 'sandbox',
            'external_id' => $externalId,
            'external_sku' => $product->sku,
            'metadata' => [
                'sandbox' => true,
                'external_name' => $externalName,
                'matched_by' => 'exact_name',
                'category' => $catalogProduct['dsCategoria'],
                'last_price' => $catalogProduct['vlItem'],
                'last_stock' => $catalogProduct['qtEstoque'],
            ],
        ] );

        $this->info( sprintf(
            'Mapeamento criado: produto local %s → idCardapio %s.',
            $product->sku,
            $mapping->external_id
        ) );

        return self::SUCCESS;
    }
}
