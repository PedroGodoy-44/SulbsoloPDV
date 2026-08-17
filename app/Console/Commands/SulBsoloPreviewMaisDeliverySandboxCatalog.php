<?php

namespace App\Console\Commands;

use App\Models\ExternalProductMapping;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use RuntimeException;
use Throwable;

final class SulBsoloPreviewMaisDeliverySandboxCatalog extends Command
{
    private const MAX_PRODUCT_BATCH_SIZE = 500;

    protected $signature = 'sulbsolo:mais-delivery:preview-sandbox-catalog
        {--limit=500 : Quantidade máxima de produtos permitida na prévia}';

    protected $description = 'Valida e exibe o catálogo real que será preparado para o sandbox, sem chamar a API';

    public function handle(): int
    {
        try {
            if ( ! (bool) config( 'services.mais_delivery.sandbox', true ) ) {
                throw new LogicException(
                    'A prévia de catálogo desta etapa está restrita ao sandbox.'
                );
            }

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

            $mappedProductIds = ExternalProductMapping::query()
                ->where( 'channel', ExternalProductMapping::CHANNEL_MAIS_DELIVERY )
                ->where( 'environment', ExternalProductMapping::ENVIRONMENT_SANDBOX )
                ->pluck( 'product_id' )
                ->mapWithKeys(
                    static fn ( mixed $productId ): array => [(int) $productId => true]
                )
                ->all();

            $duplicateNames = $products
                ->groupBy(
                    static fn ( object $product ): string => Str::lower(
                        trim( (string) $product->name )
                    )
                )
                ->filter(
                    static fn ( mixed $matches ): bool => count( $matches ) > 1
                )
                ->keys()
                ->all();

            $preview = [];
            $errors = [];

            foreach ( $products as $product ) {
                $issues = $this->validateProduct(
                    $product,
                    $duplicateNames
                );

                if ( $issues !== [] ) {
                    $errors[] = [
                        $product->id,
                        $product->sku,
                        $product->name,
                        implode( '; ', $issues ),
                    ];

                    continue;
                }

                $preview[] = [
                    $product->id,
                    $product->sku,
                    $this->externalName( $product ),
                    $product->category,
                    $this->formatBrazilianPrice(
                        (float) $product->sale_price_gross
                    ),
                    $this->formatQuantity(
                        (float) $product->quantity
                    ),
                    isset( $mappedProductIds[(int) $product->id] )
                        ? 'SIM'
                        : 'NÃO',
                ];
            }

            if ( $preview !== [] ) {
                $this->table(
                    [
                        'ID',
                        'SKU',
                        'Nome no sandbox',
                        'Categoria',
                        'Preço',
                        'Estoque',
                        'Mapeado',
                    ],
                    $preview
                );
            }

            if ( $errors !== [] ) {
                $this->error(
                    'O catálogo contém produtos que impedem a publicação.'
                );
                $this->table(
                    ['ID', 'SKU', 'Produto', 'Problemas'],
                    $errors
                );

                return self::FAILURE;
            }

            $mappedCount = count( array_filter(
                $preview,
                static fn ( array $row ): bool => $row[6] === 'SIM'
            ) );

            $this->info( sprintf(
                'Catálogo válido: %d produtos, %d já mapeados e %d pendentes.',
                count( $preview ),
                $mappedCount,
                count( $preview ) - $mappedCount
            ) );
            $this->warn(
                'DRY-RUN LOCAL: nenhuma chamada ao Mais Delivery foi realizada.'
            );

            return self::SUCCESS;
        } catch ( Throwable $exception ) {
            $this->error( $exception->getMessage() );

            return self::FAILURE;
        }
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
                'units.identifier as unit_identifier',
                'quantities.quantity',
                'quantities.is_weighable',
                'quantities.sale_price_gross',
            ] )
            ->orderBy( 'products.id' )
            ->limit( $limit + 1 )
            ->get();
    }

    /**
     * @param  list<string> $duplicateNames
     * @return list<string>
     */
    private function validateProduct(
        object $product,
        array $duplicateNames
    ): array {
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

        if ( in_array( Str::lower( $name ), $duplicateNames, true ) ) {
            $issues[] = 'nome duplicado no catálogo local';
        }

        return $issues;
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

    private function formatBrazilianPrice( float $price ): string
    {
        return number_format( $price, 2, ',', '' );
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
