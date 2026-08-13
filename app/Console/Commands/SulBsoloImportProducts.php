<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductHistory;
use App\Models\Role;
use App\Models\Unit;
use App\Models\UnitGroup;
use App\Services\ProductCategoryService;
use App\Services\ProductService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use JsonException;
use RuntimeException;
use Throwable;

class SulBsoloImportProducts extends Command
{
    protected $signature = 'sulbsolo:import-products
        {path=storage/app/imports/sulbsolo_produtos_migracao_multicanal.json : Caminho do JSON de migração}
        {--execute : Efetiva a importação. Sem esta opção, roda apenas em dry-run}';

    protected $description = 'Importa produtos e estoque inicial da Sul Bsolo para o NexoPOS';

    public function handle(ProductService $productService, ProductCategoryService $categoryService): int
    {
        try {
            $path = (string) $this->argument('path');
            $path = str_starts_with($path, DIRECTORY_SEPARATOR) ? $path : base_path($path);

            if (! is_file($path)) {
                $this->error("Arquivo não encontrado: {$path}");
                return self::FAILURE;
            }

            $items = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

            if (! is_array($items)) {
                throw new RuntimeException('O JSON não contém uma lista de produtos.');
            }

            $admin = Role::namespace('admin')?->users->first();
            if (! $admin) {
                throw new RuntimeException('Usuário administrador não encontrado.');
            }

            Auth::loginUsingId($admin->id);

            $category = ProductCategory::where('name', 'Catálogo - Sul Bsolo')->first();
            $unitGroup = UnitGroup::where('name', 'Countable')->first();
            $unit = Unit::where('identifier', 'piece')->first();

            if (! $category || ! $unitGroup || ! $unit) {
                throw new RuntimeException('Categoria, grupo de unidade ou unidade base não encontrados.');
            }

            $execute = (bool) $this->option('execute');
            $summary = [
                'total' => count($items),
                'imported' => 0,
                'existing' => 0,
                'unknown_stock' => 0,
                'divergent_stock' => 0,
                'without_price' => 0,
                'errors' => 0,
            ];

            $rows = [];

            foreach ($items as $item) {
                $sku = data_get($item, 'mercado_livre.seller_sku') ?: sprintf('SULBSOLO-%04d', (int) ($item['codigo_pdv'] ?? 0));
                $name = trim((string) ($item['nome'] ?? ''));
                $stock = $item['estoque_10_08_2026'] ?? null;
                $legacyStock = $item['saldo_legado_pdv'] ?? null;
                $price = $item['preco_venda'] ?? null;

                if ($stock === null) {
                    $summary['unknown_stock']++;
                }

                if ($stock !== $legacyStock) {
                    $summary['divergent_stock']++;
                }

                if ($price === null) {
                    $summary['without_price']++;
                }

                $exists = Product::where('sku', $sku)->exists();
                if ($exists) {
                    $summary['existing']++;
                }

                $rows[] = [
                    $item['codigo_pdv'] ?? '-',
                    $sku,
                    mb_strimwidth($name, 0, 42, '…'),
                    $stock === null ? 'REVISAR' : (string) $stock,
                    $stock !== $legacyStock ? 'SIM' : 'não',
                    $exists ? 'JÁ EXISTE' : ($execute ? 'IMPORTAR' : 'DRY-RUN'),
                ];
            }

            $this->table(
                ['PDV', 'SKU', 'Produto', 'Estoque', 'Divergência', 'Ação'],
                $rows
            );

            $this->newLine();
            $this->line("Total: {$summary['total']}");
            $this->line("Já existentes: {$summary['existing']}");
            $this->line("Sem estoque conhecido: {$summary['unknown_stock']}");
            $this->line("Com divergência legado x apurado: {$summary['divergent_stock']}");
            $this->line("Sem preço de venda: {$summary['without_price']}");

            if (! $execute) {
                $this->warn('DRY-RUN: nenhuma alteração foi gravada.');
                $this->info('Para importar de verdade, repita o comando com --execute.');
                return self::SUCCESS;
            }

            DB::transaction(function () use ($items, $admin, $category, $unitGroup, $unit, $productService, &$summary) {
                foreach ($items as $item) {
                    $sku = data_get($item, 'mercado_livre.seller_sku') ?: sprintf('SULBSOLO-%04d', (int) ($item['codigo_pdv'] ?? 0));

                    if (Product::where('sku', $sku)->exists()) {
                        continue;
                    }

                    $name = trim((string) ($item['nome'] ?? ''));
                    if ($name === '') {
                        $summary['errors']++;
                        throw new RuntimeException("Produto sem nome no codigo_pdv {$item['codigo_pdv']}");
                    }

                    $gtin = trim((string) ($item['gtin'] ?? ''));
                    $price = $item['preco_venda'] ?? null;
                    $stock = $item['estoque_10_08_2026'] ?? null;

                    $result = $productService->create([
                        'product_type' => 'product',
                        'name' => $name,
                        'sku' => $sku,
                        'barcode' => $gtin,
                        'barcode_type' => $this->barcodeType($gtin),
                        'category_id' => $category->id,
                        'description' => (string) ($item['descricao_mais_delivery'] ?? $name),
                        'type' => Product::TYPE_MATERIALIZED,
                        'status' => $price === null ? Product::STATUS_UNAVAILABLE : Product::STATUS_AVAILABLE,
                        'stock_management' => Product::STOCK_MANAGEMENT_ENABLED,
                        'tax_group_id' => null,
                        'tax_type' => null,
                        'author_id' => $admin->id,
                        'images' => [],
                        'units' => [
                            'unit_group' => $unitGroup->id,
                            'accurate_tracking' => false,
                            'auto_cogs' => true,
                            'selling_group' => [[
                                'unit_id' => $unit->id,
                                'sale_price_edit' => (float) ($price ?? 0),
                                'wholesale_price_edit' => 0,
                                'low_quantity' => 0,
                                'stock_alert_enabled' => false,
                                'cogs' => 0,
                                'visible' => true,
                                'is_weighable' => false,
                            ]],
                        ],
                    ]);

                    $product = $result['data']['product'];

                    if ($stock !== null && (float) $stock > 0) {
                        $productService->stockAdjustment(ProductHistory::ACTION_SET, [
                            'product_id' => $product->id,
                            'unit_id' => $unit->id,
                            'unit_price' => 0,
                            'total_price' => 0,
                            'quantity' => (float) $stock,
                            'author' => $admin->id,
                        ]);
                    }

                    $summary['imported']++;
                }
            });

            $categoryService->computeProducts($category);

            $this->newLine();
            $this->info("Importação concluída. Produtos criados: {$summary['imported']}");
            $this->line("Produtos ignorados por já existirem: {$summary['existing']}");
            $this->line("Registros sem estoque inicial: {$summary['unknown_stock']}");

            return self::SUCCESS;
        } catch (JsonException $e) {
            $this->error('JSON inválido: ' . $e->getMessage());
            return self::FAILURE;
        } catch (Throwable $e) {
            $this->error($e->getMessage());
            return self::FAILURE;
        }
    }

    private function barcodeType(string $barcode): string
    {
        if ($barcode === '') {
            return 'code128';
        }

        if (! ctype_digit($barcode)) {
            return 'code128';
        }

        return match (strlen($barcode)) {
            8 => 'ean8',
            12 => 'upca',
            13 => 'ean13',
            default => 'code128',
        };
    }
}
