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
                    $externalName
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
                'Será enviado um único cadastro inativo, com preço 0,01 e estoque zero.'
            );

            $client->createProducts( [
                [
                    'dsNome' => $externalName,
                    'dsCategoria' => 'INTEGRACAO SULBSOLO',
                    'dsDescricao' => sprintf(
                        'Teste de integração do produto local %s, ID %s. Não utilizar.',
                        $product->sku,
                        $product->id
                    ),
                    'vlItem' => '0,01',
                    'qtEstoque' => '0',
                    'flgAtivo' => '0',
                ],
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
                $externalName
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
        string $externalName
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
