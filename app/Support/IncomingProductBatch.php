<?php

namespace App\Support;

use InvalidArgumentException;
use JsonException;
use RuntimeException;

final class IncomingProductBatch
{
    /**
     * @return array{
     *     batch_reference: string,
     *     items: list<array{
     *         name: string,
     *         category: string,
     *         description: string,
     *         barcode: string,
     *         box_barcode: string|null,
     *         price: float,
     *         received_quantity: float
     *     }>
     * }
     *
     * @throws JsonException
     */
    public static function fromPath( string $path ): array
    {
        if ( ! is_file( $path ) ) {
            throw new RuntimeException( "Arquivo não encontrado: {$path}" );
        }

        $data = json_decode(
            file_get_contents( $path ),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        if ( ! is_array( $data ) ) {
            throw new InvalidArgumentException(
                'O arquivo precisa conter um objeto JSON.'
            );
        }

        return self::normalize( $data );
    }

    /**
     * @param array<string, mixed> $data
     * @return array{
     *     batch_reference: string,
     *     items: list<array{
     *         name: string,
     *         category: string,
     *         description: string,
     *         barcode: string,
     *         box_barcode: string|null,
     *         price: float,
     *         received_quantity: float
     *     }>
     * }
     */
    public static function normalize( array $data ): array
    {
        $batchReference = trim(
            (string) ( $data['batch_reference'] ?? '' )
        );
        $items = $data['items'] ?? null;

        if ( $batchReference === '' ) {
            throw new InvalidArgumentException(
                'O campo batch_reference é obrigatório.'
            );
        }

        if ( ! is_array( $items ) || $items === [] ) {
            throw new InvalidArgumentException(
                'O lote precisa conter pelo menos um produto.'
            );
        }

        $normalizedItems = [];
        $barcodes = [];

        foreach ( array_values( $items ) as $index => $item ) {
            if ( ! is_array( $item ) ) {
                throw new InvalidArgumentException( sprintf(
                    'O produto na posição %d deve ser um objeto.',
                    $index + 1
                ) );
            }

            $name = self::requiredString( $item, 'name', $index );
            $category = self::requiredString(
                $item,
                'category',
                $index
            );
            $barcode = self::requiredString(
                $item,
                'barcode',
                $index
            );
            $price = self::positiveNumber( $item, 'price', $index );
            $quantity = self::positiveNumber(
                $item,
                'received_quantity',
                $index
            );

            if ( isset( $barcodes[$barcode] ) ) {
                throw new InvalidArgumentException( sprintf(
                    'O código %s está repetido no lote.',
                    $barcode
                ) );
            }

            $barcodes[$barcode] = true;
            $boxBarcode = trim(
                (string) ( $item['box_barcode'] ?? '' )
            );
            $description = trim(
                (string) ( $item['description'] ?? $name )
            );

            $normalizedItems[] = [
                'name' => $name,
                'category' => $category,
                'description' => $description === '' ? $name : $description,
                'barcode' => $barcode,
                'box_barcode' => $boxBarcode === '' ? null : $boxBarcode,
                'price' => $price,
                'received_quantity' => $quantity,
            ];
        }

        return [
            'batch_reference' => $batchReference,
            'items' => $normalizedItems,
        ];
    }

    /**
     * @param array<string, mixed> $item
     */
    private static function requiredString(
        array $item,
        string $field,
        int $index
    ): string {
        $value = trim( (string) ( $item[$field] ?? '' ) );

        if ( $value === '' ) {
            throw new InvalidArgumentException( sprintf(
                'O campo %s do produto %d é obrigatório.',
                $field,
                $index + 1
            ) );
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $item
     */
    private static function positiveNumber(
        array $item,
        string $field,
        int $index
    ): float {
        $value = $item[$field] ?? null;

        if ( ! is_int( $value ) && ! is_float( $value ) ) {
            throw new InvalidArgumentException( sprintf(
                'O campo %s do produto %d deve ser numérico.',
                $field,
                $index + 1
            ) );
        }

        if ( ! is_finite( (float) $value ) || (float) $value <= 0 ) {
            throw new InvalidArgumentException( sprintf(
                'O campo %s do produto %d deve ser maior que zero.',
                $field,
                $index + 1
            ) );
        }

        return (float) $value;
    }
}
