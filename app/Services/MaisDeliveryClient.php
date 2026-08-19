<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use LogicException;
use RuntimeException;

final class MaisDeliveryClient
{
    private const MAX_PRODUCT_BATCH_SIZE = 500;

    /**
     * @return array<string, mixed>|list<mixed>
     */
    public function listProducts(): array
    {
        $response = $this->request()->post(
            $this->requiredString( 'endpoint' ),
            $this->basePayload( 5 )
        )->throw();

        $products = $response->json();

        if ( ! is_array( $products ) ) {
            throw new RuntimeException(
                'A resposta do Mais Delivery não contém JSON válido.'
            );
        }

        return $products;
    }

    /**
     * @return array<string, mixed>|list<mixed>
     */
    public function listProductionProducts(): array
    {
        $response = $this->productionRequest()->post(
            $this->requiredString( 'endpoint' ),
            $this->basePayload( 5, false )
        )->throw();

        $products = $response->json();

        if ( ! is_array( $products ) ) {
            throw new RuntimeException(
                'A resposta do Mais Delivery não contém JSON válido.'
            );
        }

        return $products;
    }

    /**
     * @param list<array<string, mixed>> $products
     */
    public function createProducts( array $products ): void
    {
        $products = $this->normalizeCreateProducts( $products );

        $this->request()->post(
            $this->requiredString( 'endpoint' ),
            [
                ...$this->basePayload( 9 ),
                'produtos' => $products,
            ]
        )->throw();
    }

    /**
     * @param list<array<string, mixed>> $products
     */
    public function createProductionProducts( array $products ): void
    {
        $products = $this->normalizeCreateProducts( $products );

        $response = $this->productionRequest()->post(
            $this->requiredString( 'endpoint' ),
            [
                ...$this->basePayload( 9, false ),
                'produtos' => $products,
            ]
        )->throw();

        if ( trim( $response->body() ) === '' ) {
            return;
        }

        $payload = $response->json();

        if (
            is_array( $payload )
            && strtoupper( (string) ( $payload['retorno'] ?? '' ) ) === 'NOK'
        ) {
            throw new RuntimeException(
                trim( (string) ( $payload['mensagem'] ?? '' ) )
                    ?: 'O Mais Delivery recusou o cadastro em produção.'
            );
        }
    }

    /**
     * @param list<array{idCardapio: int|string, quantidade: int|float|string}> $products
     */
    public function updateStock( array $products ): void
    {
        $products = $this->normalizeStockUpdates( $products );

        $this->request()->post(
            $this->requiredString( 'endpoint' ),
            [
                ...$this->basePayload( 6 ),
                'produtos' => $products,
            ]
        )->throw();
    }

    /**
     * @param list<array{idCardapio: int|string, quantidade: int|float|string}> $products
     */
    public function updateProductionStock( array $products ): void
    {
        $products = $this->normalizeStockUpdates( $products );

        $response = $this->productionRequest()->post(
            $this->requiredString( 'endpoint' ),
            [
                ...$this->basePayload( 6, false ),
                'produtos' => $products,
            ]
        )->throw();

        if ( trim( $response->body() ) === '' ) {
            return;
        }

        $payload = $response->json();

        if (
            is_array( $payload )
            && strtoupper( (string) ( $payload['retorno'] ?? '' ) ) === 'NOK'
        ) {
            throw new RuntimeException(
                trim( (string) ( $payload['mensagem'] ?? '' ) )
                    ?: 'O Mais Delivery recusou a atualização do estoque em produção.'
            );
        }
    }

    /**
     * @param list<array<string, mixed>> $products
     * @return list<array{
     *     dsNome: string,
     *     dsCategoria: string,
     *     dsDescricao: string,
     *     vlItem: string,
     *     qtEstoque: string,
     *     flgAtivo: string
     * }>
     */
    private function normalizeCreateProducts( array $products ): array
    {
        $productCount = count( $products );

        if ( $productCount === 0 ) {
            throw new InvalidArgumentException(
                'Informe pelo menos um produto para cadastrar.'
            );
        }

        if ( $productCount > self::MAX_PRODUCT_BATCH_SIZE ) {
            throw new InvalidArgumentException(
                'O Mais Delivery aceita no máximo 500 produtos por lote.'
            );
        }

        $normalizedProducts = [];

        foreach ( array_values( $products ) as $index => $product ) {
            if ( ! is_array( $product ) ) {
                throw new InvalidArgumentException(
                    sprintf(
                        'O produto na posição %d deve ser um objeto.',
                        $index + 1
                    )
                );
            }

            $price = $this->requiredProductString(
                $product,
                'vlItem',
                $index
            );

            if ( ! preg_match( '/^\d+,\d{2}$/D', $price ) ) {
                throw new InvalidArgumentException(
                    sprintf(
                        'O campo vlItem do produto %d deve usar o formato brasileiro, como 10,00.',
                        $index + 1
                    )
                );
            }

            $normalizedProducts[] = [
                'dsNome' => $this->requiredProductString(
                    $product,
                    'dsNome',
                    $index
                ),
                'dsCategoria' => $this->requiredProductString(
                    $product,
                    'dsCategoria',
                    $index
                ),
                'dsDescricao' => $this->requiredProductString(
                    $product,
                    'dsDescricao',
                    $index,
                    allowEmpty: true
                ),
                'vlItem' => $price,
                'qtEstoque' => $this->normalizeStock(
                    $product,
                    $index
                ),
                'flgAtivo' => $this->normalizeActiveFlag(
                    $product,
                    $index
                ),
            ];
        }

        return $normalizedProducts;
    }

    /**
     * @param array<string, mixed> $product
     */
    private function requiredProductString(
        array $product,
        string $field,
        int $index,
        bool $allowEmpty = false
    ): string {
        if (
            ! array_key_exists( $field, $product )
            || ! is_string( $product[$field] )
        ) {
            throw new InvalidArgumentException(
                sprintf(
                    'O campo %s do produto %d deve ser uma string.',
                    $field,
                    $index + 1
                )
            );
        }

        $value = trim( $product[$field] );

        if ( ! $allowEmpty && $value === '' ) {
            throw new InvalidArgumentException(
                sprintf(
                    'O campo %s do produto %d é obrigatório.',
                    $field,
                    $index + 1
                )
            );
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $product
     */
    private function normalizeStock(
        array $product,
        int $index
    ): string {
        $stock = $product['qtEstoque'] ?? null;

        if (
            ! is_int( $stock )
            && ! is_float( $stock )
            && ! is_string( $stock )
        ) {
            throw new InvalidArgumentException(
                sprintf(
                    'O campo qtEstoque do produto %d deve ser numérico.',
                    $index + 1
                )
            );
        }

        $stock = trim( (string) $stock );

        if ( ! preg_match( '/^\d+(?:\.\d+)?$/D', $stock ) ) {
            throw new InvalidArgumentException(
                sprintf(
                    'O campo qtEstoque do produto %d deve ser zero ou um número positivo.',
                    $index + 1
                )
            );
        }

        return $stock;
    }

    /**
     * @param array<string, mixed> $product
     */
    private function normalizeActiveFlag(
        array $product,
        int $index
    ): string {
        $active = $product['flgAtivo'] ?? null;

        if ( ! in_array( $active, [0, 1, '0', '1'], true ) ) {
            throw new InvalidArgumentException(
                sprintf(
                    'O campo flgAtivo do produto %d deve ser 0 ou 1.',
                    $index + 1
                )
            );
        }

        return (string) $active;
    }

    /**
     * @param  list<array<string, mixed>>                       $products
     * @return list<array{idCardapio: int, quantidade: string}>
     */
    private function normalizeStockUpdates( array $products ): array
    {
        $productCount = count( $products );

        if ( $productCount === 0 ) {
            throw new InvalidArgumentException(
                'Informe pelo menos um produto para atualizar o estoque.'
            );
        }

        if ( $productCount > self::MAX_PRODUCT_BATCH_SIZE ) {
            throw new InvalidArgumentException(
                'O Mais Delivery aceita no máximo 500 produtos por lote.'
            );
        }

        $normalizedProducts = [];

        foreach ( array_values( $products ) as $index => $product ) {
            if ( ! is_array( $product ) ) {
                throw new InvalidArgumentException(
                    sprintf(
                        'O produto na posição %d deve ser um objeto.',
                        $index + 1
                    )
                );
            }

            $externalId = $product['idCardapio'] ?? null;

            if ( ! is_int( $externalId ) && ! is_string( $externalId ) ) {
                throw new InvalidArgumentException(
                    sprintf(
                        'O campo idCardapio do produto %d é obrigatório.',
                        $index + 1
                    )
                );
            }

            $externalId = trim( (string) $externalId );

            if ( ! ctype_digit( $externalId ) || (int) $externalId <= 0 ) {
                throw new InvalidArgumentException(
                    sprintf(
                        'O campo idCardapio do produto %d deve ser um número positivo.',
                        $index + 1
                    )
                );
            }

            $quantity = $product['quantidade'] ?? null;

            if (
                ! is_int( $quantity )
                && ! is_float( $quantity )
                && ! is_string( $quantity )
            ) {
                throw new InvalidArgumentException(
                    sprintf(
                        'O campo quantidade do produto %d deve ser numérico.',
                        $index + 1
                    )
                );
            }

            $quantity = trim( (string) $quantity );

            if ( ! preg_match( '/^\d+(?:\.\d+)?$/D', $quantity ) ) {
                throw new InvalidArgumentException(
                    sprintf(
                        'O campo quantidade do produto %d deve ser zero ou um número positivo.',
                        $index + 1
                    )
                );
            }

            $normalizedProducts[] = [
                'idCardapio' => (int) $externalId,
                'quantidade' => $quantity,
            ];
        }

        return $normalizedProducts;
    }

    private function request(): PendingRequest
    {
        if ( ! (bool) config( 'services.mais_delivery.sandbox', true ) ) {
            throw new LogicException(
                'O cliente Mais Delivery desta etapa está restrito ao sandbox.'
            );
        }

        return Http::acceptJson()
            ->asJson()
            ->withHeaders( [
                'Accesstoken' => $this->requiredString(
                    'access_token'
                ),
                'Authorization' => 'Basic '
                    . $this->requiredString( 'basic_auth' ),
            ] )
            ->connectTimeout( 5 )
            ->timeout(
                (int) config( 'services.mais_delivery.timeout', 15 )
            );
    }

    private function productionRequest(): PendingRequest
    {
        if ( ! (bool) config(
            'services.mais_delivery.production_enabled',
            false
        ) ) {
            throw new LogicException(
                'O acesso ao Mais Delivery de produção não foi habilitado explicitamente.'
            );
        }

        return Http::acceptJson()
            ->asJson()
            ->withHeaders( [
                'Accesstoken' => $this->requiredString(
                    'production_access_token'
                ),
                'Authorization' => 'Basic '
                    . $this->requiredString( 'production_basic_auth' ),
            ] )
            ->connectTimeout( 5 )
            ->timeout(
                (int) config( 'services.mais_delivery.timeout', 15 )
            );
    }

    /**
     * @return array{
     *     nrOperacao: int,
     *     sandBox: bool,
     *     idEmpresaIntegrada: int,
     *     idOrigem: 11,
     *     idRestaurante: int
     * }
     */
    private function basePayload(
        int $operation,
        bool $sandbox = true
    ): array {
        $originId = (int) config(
            'services.mais_delivery.origin_id',
            11
        );

        if ( $originId !== 11 ) {
            throw new LogicException(
                'O idOrigem da API Mais Delivery deve ser 11.'
            );
        }

        $prefix = $sandbox ? '' : 'production_';

        return [
            'nrOperacao' => $operation,
            'sandBox' => $sandbox,
            'idEmpresaIntegrada' => $this->requiredPositiveInteger(
                $prefix . 'company_id'
            ),
            'idOrigem' => 11,
            'idRestaurante' => $this->requiredPositiveInteger(
                $prefix . 'restaurant_id'
            ),
        ];
    }

    private function requiredPositiveInteger( string $key ): int
    {
        $value = (int) config(
            "services.mais_delivery.{$key}",
            0
        );

        if ( $value <= 0 ) {
            throw new RuntimeException(
                "A configuração services.mais_delivery.{$key} deve ser um número positivo."
            );
        }

        return $value;
    }

    private function requiredString( string $key ): string
    {
        $value = trim(
            (string) config(
                "services.mais_delivery.{$key}",
                ''
            )
        );

        if ( $value === '' ) {
            throw new RuntimeException(
                "A configuração services.mais_delivery.{$key} é obrigatória."
            );
        }

        return $value;
    }
}
