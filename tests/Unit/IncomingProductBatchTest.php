<?php

namespace Tests\Unit;

use App\Support\IncomingProductBatch;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class IncomingProductBatchTest extends TestCase
{
    public function test_it_normalizes_the_approved_receipt(): void
    {
        $batch = IncomingProductBatch::fromPath(
            dirname( __DIR__, 2 )
                . '/storage/app/imports/recebimento-2026-08-19-01.json'
        );

        $this->assertSame(
            'recebimento-2026-08-19-01',
            $batch['batch_reference']
        );
        $this->assertCount( 31, $batch['items'] );
        $this->assertSame(
            771.0,
            array_sum( array_column(
                $batch['items'],
                'received_quantity'
            ) )
        );

        $plutonita = array_values( array_filter(
            $batch['items'],
            static fn ( array $item ): bool => $item['barcode']
                === '7891118025985'
        ) )[0];
        $bob = array_values( array_filter(
            $batch['items'],
            static fn ( array $item ): bool => $item['barcode']
                === '06746'
        ) )[0];

        $this->assertSame( 1.0, $plutonita['price'] );
        $this->assertSame( 1.0, $bob['received_quantity'] );
        $this->assertSame( 'Energéticos', $bob['category'] );
    }

    public function test_it_rejects_a_repeated_barcode(): void
    {
        $this->expectException( InvalidArgumentException::class );

        IncomingProductBatch::normalize( [
            'batch_reference' => 'lote-teste',
            'items' => [
                $this->item(),
                $this->item(),
            ],
        ] );
    }

    /**
     * @return array<string, mixed>
     */
    private function item(): array
    {
        return [
            'name' => 'Produto teste',
            'category' => 'Categoria teste',
            'barcode' => '7890000000000',
            'price' => 10.0,
            'received_quantity' => 1,
        ];
    }
}
