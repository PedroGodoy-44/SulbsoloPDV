<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductHistory;
use App\Models\ProductUnitQuantity;
use App\Models\Role;
use App\Models\Unit;
use App\Models\UnitGroup;
use App\Services\ProductCategoryService;
use App\Services\ProductService;
use App\Support\IncomingProductBatch;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;

final class SulBsoloReceiveProducts extends Command
{
    protected $signature = 'sulbsolo:receive-products
        {path=storage/app/imports/recebimento-2026-08-19-01.json : Caminho do JSON de recebimento}
        {--execute : Cria ou atualiza produtos e soma o estoque recebido}';

    protected $description = 'Confere e registra um recebimento de produtos de forma idempotente';

    public function handle(
        ProductService $productService,
        ProductCategoryService $categoryService
    ): int {
        try {
            $path = (string) $this->argument( 'path' );
            $path = str_starts_with( $path, DIRECTORY_SEPARATOR )
                ? $path
                : base_path( $path );
            $batch = IncomingProductBatch::fromPath( $path );

            if ( ! Schema::hasTable( 'sulbsolo_product_receipts' ) ) {
                throw new RuntimeException(
                    'Execute as migrations antes de processar recebimentos.'
                );
            }

            $preview = $this->preview( $batch );

            $this->table(
                [
                    'Código',
                    'Produto',
                    'Categoria',
                    'Preço',
                    'Entrada',
                    'Antes',
                    'Depois',
                    'Ação',
                ],
                $preview['rows']
            );

            $this->line( sprintf(
                'Lote: %s | Produtos: %d | Entrada total: %s unidades.',
                $batch['batch_reference'],
                count( $batch['items'] ),
                $this->formatQuantity( $preview['received_quantity'] )
            ) );

            if ( ! $this->option( 'execute' ) ) {
                $this->warn( 'DRY-RUN: nenhuma alteração foi gravada.' );
                $this->line(
                    'Para aplicar, repita o comando com --execute.'
                );

                return self::SUCCESS;
            }

            if ( $preview['pending'] === 0 ) {
                $this->info(
                    'Este lote já foi aplicado integralmente. Nada a fazer.'
                );

                return self::SUCCESS;
            }

            if ( ! $this->confirm( sprintf(
                'Aplicar %d entradas pendentes e somar o estoque?',
                $preview['pending']
            ) ) ) {
                $this->warn( 'Operação cancelada.' );

                return self::SUCCESS;
            }

            $admin = Role::namespace( 'admin' )?->users->first();

            if ( ! $admin ) {
                throw new RuntimeException(
                    'Usuário administrador não encontrado.'
                );
            }

            $unitGroup = UnitGroup::query()
                ->where( 'name', 'Countable' )
                ->first();
            $unit = Unit::query()
                ->where( 'identifier', 'piece' )
                ->first();

            if ( ! $unitGroup || ! $unit ) {
                throw new RuntimeException(
                    'Grupo Countable ou unidade piece não encontrado.'
                );
            }

            Auth::loginUsingId( $admin->id );

            $result = DB::transaction( fn (): array => $this->apply(
                $batch,
                $admin->id,
                $unitGroup,
                $unit,
                $productService,
                $categoryService
            ) );

            $this->info( sprintf(
                'Recebimento concluído: %d produtos criados, %d atualizados e %d já aplicados.',
                $result['created'],
                $result['updated'],
                $result['skipped']
            ) );
            $this->line(
                'Agora execute a prévia do catálogo do Mais Delivery.'
            );

            return self::SUCCESS;
        } catch ( Throwable $exception ) {
            $this->error( $exception->getMessage() );

            return self::FAILURE;
        }
    }

    /**
     * @param  array{batch_reference: string, items: list<array<string, mixed>>}             $batch
     * @return array{rows: list<array<int, string>>, received_quantity: float, pending: int}
     */
    private function preview( array $batch ): array
    {
        $rows = [];
        $receivedQuantity = 0.0;
        $pending = 0;

        foreach ( $batch['items'] as $item ) {
            $product = $this->findProduct( $item['barcode'] );
            $currentStock = $product instanceof Product
                ? $this->baseUnitQuantity( $product )->quantity
                : 0;
            $applied = DB::table( 'sulbsolo_product_receipts' )
                ->where( 'batch_reference', $batch['batch_reference'] )
                ->where( 'barcode', $item['barcode'] )
                ->exists();

            $receivedQuantity += $item['received_quantity'];

            if ( ! $applied ) {
                $pending++;
            }

            $rows[] = [
                $item['barcode'],
                mb_strimwidth( $item['name'], 0, 34, '…' ),
                $item['category'],
                number_format( $item['price'], 2, ',', '.' ),
                $this->formatQuantity( $item['received_quantity'] ),
                $this->formatQuantity( $currentStock ),
                $this->formatQuantity(
                    $currentStock + ( $applied ? 0 : $item['received_quantity'] )
                ),
                $applied
                    ? 'JÁ APLICADO'
                    : ( $product instanceof Product ? 'ATUALIZAR' : 'CRIAR' ),
            ];
        }

        return [
            'rows' => $rows,
            'received_quantity' => $receivedQuantity,
            'pending' => $pending,
        ];
    }

    /**
     * @param  array{batch_reference: string, items: list<array<string, mixed>>} $batch
     * @return array{created: int, updated: int, skipped: int}
     */
    private function apply(
        array $batch,
        int $authorId,
        UnitGroup $unitGroup,
        Unit $unit,
        ProductService $productService,
        ProductCategoryService $categoryService
    ): array {
        $created = 0;
        $updated = 0;
        $skipped = 0;
        $categories = [];

        foreach ( $batch['items'] as $item ) {
            if ( DB::table( 'sulbsolo_product_receipts' )
                ->where( 'batch_reference', $batch['batch_reference'] )
                ->where( 'barcode', $item['barcode'] )
                ->exists() ) {
                $skipped++;

                continue;
            }

            $category = ProductCategory::query()
                ->where( 'name', $item['category'] )
                ->first();

            if ( ! $category instanceof ProductCategory ) {
                $category = $categoryService->create( [
                    'name' => $item['category'],
                    'description' => sprintf(
                        'Categoria operacional da Sul Bsolo: %s.',
                        $item['category']
                    ),
                    'displays_on_pos' => true,
                ] )['data']['category'];
            }

            $categories[$category->id] = $category;
            $product = $this->findProduct( $item['barcode'] );

            if ( $product instanceof Product ) {
                $product->forceFill( [
                    'name' => $item['name'],
                    'description' => $item['description'],
                    'category_id' => $category->id,
                    'status' => Product::STATUS_AVAILABLE,
                    'stock_management' => Product::STOCK_MANAGEMENT_ENABLED,
                ] )->save();

                $unitQuantity = $this->baseUnitQuantity( $product );
                $this->updatePrice( $unitQuantity, $item['price'] );
                $updated++;
            } else {
                $result = $productService->create( [
                    'product_type' => 'product',
                    'name' => $item['name'],
                    'sku' => $this->nextSku(),
                    'barcode' => $item['barcode'],
                    'barcode_type' => $this->barcodeType(
                        $item['barcode']
                    ),
                    'category_id' => $category->id,
                    'description' => $item['description'],
                    'type' => Product::TYPE_MATERIALIZED,
                    'status' => Product::STATUS_AVAILABLE,
                    'stock_management' => Product::STOCK_MANAGEMENT_ENABLED,
                    'tax_group_id' => null,
                    'tax_type' => null,
                    'author_id' => $authorId,
                    'images' => [],
                    'units' => [
                        'unit_group' => $unitGroup->id,
                        'accurate_tracking' => false,
                        'auto_cogs' => true,
                        'selling_group' => [[
                            'unit_id' => $unit->id,
                            'barcode' => $item['barcode'],
                            'sale_price_edit' => $item['price'],
                            'wholesale_price_edit' => 0,
                            'low_quantity' => 0,
                            'stock_alert_enabled' => false,
                            'cogs' => 0,
                            'visible' => true,
                            'is_weighable' => false,
                        ]],
                    ],
                ] );

                $product = $result['data']['product'];
                $unitQuantity = $this->baseUnitQuantity( $product );
                $created++;
            }

            $stockBefore = (float) $unitQuantity->quantity;

            $productService->stockAdjustment(
                ProductHistory::ACTION_ADDED,
                [
                    'product_id' => $product->id,
                    'unit_id' => $unitQuantity->unit_id,
                    'unit_price' => 0,
                    'total_price' => 0,
                    'quantity' => $item['received_quantity'],
                    'author' => $authorId,
                ]
            );

            $stockAfter = $productService->getQuantity(
                $product->id,
                $unitQuantity->unit_id
            );

            DB::table( 'sulbsolo_product_receipts' )->insert( [
                'batch_reference' => $batch['batch_reference'],
                'product_id' => $product->id,
                'barcode' => $item['barcode'],
                'received_quantity' => $item['received_quantity'],
                'stock_before' => $stockBefore,
                'stock_after' => $stockAfter,
                'payload' => json_encode(
                    $item,
                    JSON_UNESCAPED_SLASHES
                        | JSON_UNESCAPED_UNICODE
                        | JSON_THROW_ON_ERROR
                ),
                'created_at' => now(),
                'updated_at' => now(),
            ] );
        }

        foreach ( $categories as $category ) {
            $categoryService->computeProducts( $category );
        }

        return compact( 'created', 'updated', 'skipped' );
    }

    private function findProduct( string $barcode ): ?Product
    {
        $product = Product::query()
            ->where( 'barcode', $barcode )
            ->first();

        if ( $product instanceof Product ) {
            return $product;
        }

        return ProductUnitQuantity::query()
            ->with( 'product' )
            ->where( 'barcode', $barcode )
            ->first()?->product;
    }

    private function baseUnitQuantity(
        Product $product
    ): ProductUnitQuantity {
        $unitQuantity = ProductUnitQuantity::query()
            ->where( 'product_id', $product->id )
            ->whereHas(
                'unit',
                static fn ( $query ) => $query->where(
                    'base_unit',
                    true
                )
            )
            ->first();

        if ( ! $unitQuantity instanceof ProductUnitQuantity ) {
            throw new RuntimeException( sprintf(
                'O produto %s não possui unidade-base.',
                $product->sku
            ) );
        }

        return $unitQuantity;
    }

    private function updatePrice(
        ProductUnitQuantity $unitQuantity,
        float $price
    ): void {
        $unitQuantity->forceFill( [
            'sale_price' => $price,
            'sale_price_edit' => $price,
            'sale_price_net' => $price,
            'sale_price_gross' => $price,
            'sale_price_tax' => 0,
            'visible' => true,
        ] )->save();
    }

    private function nextSku(): string
    {
        $number = (int) Product::query()->max( 'id' ) + 1;

        do {
            $sku = sprintf( 'SULBSOLO-%04d', $number++ );
        } while ( Product::query()->where( 'sku', $sku )->exists() );

        return $sku;
    }

    private function barcodeType( string $barcode ): string
    {
        if ( ! ctype_digit( $barcode ) ) {
            return 'code128';
        }

        return match ( strlen( $barcode ) ) {
            8 => 'ean8',
            12 => 'upca',
            13 => 'ean13',
            default => 'code128',
        };
    }

    private function formatQuantity( float|int $quantity ): string
    {
        $formatted = rtrim(
            rtrim( number_format( $quantity, 5, '.', '' ), '0' ),
            '.'
        );

        return $formatted === '' ? '0' : $formatted;
    }
}
