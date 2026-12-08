<?php

namespace Tests\Feature;

use App\Models\ExternalProductMapping;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MaisDeliveryPreviewSandboxCatalogCommandTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set( 'services.mais_delivery.sandbox', true );

        $this->createSchema();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists( 'external_product_mappings' );
        Schema::dropIfExists( 'nexopos_products_unit_quantities' );
        Schema::dropIfExists( 'nexopos_units' );
        Schema::dropIfExists( 'nexopos_products' );
        Schema::dropIfExists( 'nexopos_products_categories' );

        parent::tearDown();
    }

    public function test_it_previews_a_valid_catalog_without_writing(): void
    {
        $this->createProduct();

        $this->artisan(
            'sulbsolo:mais-delivery:preview-sandbox-catalog'
        )->assertSuccessful();

        $this->assertSame(
            0,
            ExternalProductMapping::query()->count()
        );
    }

    public function test_it_counts_only_sandbox_mappings(): void
    {
        $productId = $this->createProduct();

        ExternalProductMapping::query()->create( [
            'product_id' => $productId,
            'channel' => 'mais_delivery',
            'environment' => 'production',
            'external_id' => '900001',
        ] );

        $this->artisan(
            'sulbsolo:mais-delivery:preview-sandbox-catalog'
        )->assertSuccessful();

        $this->assertSame(
            1,
            ExternalProductMapping::query()->count()
        );
    }

    public function test_it_rejects_a_product_without_price(): void
    {
        $this->createProduct( price: 0 );

        $this->artisan(
            'sulbsolo:mais-delivery:preview-sandbox-catalog'
        )->assertFailed();
    }

    public function test_it_rejects_a_product_without_category(): void
    {
        $this->createProduct( createCategory: false );

        $this->artisan(
            'sulbsolo:mais-delivery:preview-sandbox-catalog'
        )->assertFailed();
    }

    public function test_it_rejects_an_unavailable_product(): void
    {
        $this->createProduct( status: 'unavailable' );

        $this->artisan(
            'sulbsolo:mais-delivery:preview-sandbox-catalog'
        )->assertFailed();
    }

    public function test_it_rejects_more_products_than_the_limit(): void
    {
        $this->createProduct();
        $this->createProduct( id: 2, sku: 'SULBSOLO-0002' );

        $this->artisan(
            'sulbsolo:mais-delivery:preview-sandbox-catalog',
            ['--limit' => 1]
        )->assertFailed();
    }

    public function test_it_refuses_to_run_with_production_configuration(): void
    {
        $this->createProduct();
        config()->set( 'services.mais_delivery.sandbox', false );

        $this->artisan(
            'sulbsolo:mais-delivery:preview-sandbox-catalog'
        )->assertFailed();
    }

    private function createSchema(): void
    {
        Schema::dropIfExists( 'external_product_mappings' );
        Schema::dropIfExists( 'nexopos_products_unit_quantities' );
        Schema::dropIfExists( 'nexopos_units' );
        Schema::dropIfExists( 'nexopos_products' );
        Schema::dropIfExists( 'nexopos_products_categories' );

        Schema::create( 'nexopos_products_categories', function ( Blueprint $table ): void {
            $table->id();
            $table->string( 'name' );
            $table->timestamps();
        } );

        Schema::create( 'nexopos_products', function ( Blueprint $table ): void {
            $table->id();
            $table->string( 'name' );
            $table->string( 'sku' )->unique();
            $table->string( 'status' );
            $table->string( 'stock_management' );
            $table->text( 'description' )->nullable();
            $table->unsignedBigInteger( 'category_id' )->nullable();
            $table->unsignedBigInteger( 'unit_group' );
            $table->timestamps();
        } );

        Schema::create( 'nexopos_units', function ( Blueprint $table ): void {
            $table->id();
            $table->string( 'identifier' );
            $table->unsignedBigInteger( 'group_id' );
            $table->boolean( 'base_unit' );
            $table->timestamps();
        } );

        Schema::create( 'nexopos_products_unit_quantities', function ( Blueprint $table ): void {
            $table->id();
            $table->unsignedBigInteger( 'product_id' );
            $table->unsignedBigInteger( 'unit_id' );
            $table->decimal( 'quantity', 15, 5 );
            $table->boolean( 'is_weighable' )->default( false );
            $table->decimal( 'sale_price_gross', 15, 5 );
            $table->timestamps();
        } );

        $migration = require database_path(
            'migrations/2026_08_17_144151_create_external_product_mappings_table.php'
        );

        $migration->up();
    }

    private function createProduct(
        int $id = 1,
        string $sku = 'SULBSOLO-0001',
        float $price = 25,
        string $status = 'available',
        bool $createCategory = true
    ): int {
        if ( $createCategory && ! DB::table( 'nexopos_products_categories' )->where( 'id', 1 )->exists() ) {
            DB::table( 'nexopos_products_categories' )->insert( [
                'id' => 1,
                'name' => 'Catálogo - Sul Bsolo',
                'created_at' => now(),
                'updated_at' => now(),
            ] );
        }

        if ( ! DB::table( 'nexopos_units' )->where( 'id', 1 )->exists() ) {
            DB::table( 'nexopos_units' )->insert( [
                'id' => 1,
                'identifier' => 'piece',
                'group_id' => 1,
                'base_unit' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ] );
        }

        DB::table( 'nexopos_products' )->insert( [
            'id' => $id,
            'name' => 'Produto ' . $id,
            'sku' => $sku,
            'status' => $status,
            'stock_management' => 'enabled',
            'description' => 'Produto de teste',
            'category_id' => 1,
            'unit_group' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ] );

        DB::table( 'nexopos_products_unit_quantities' )->insert( [
            'product_id' => $id,
            'unit_id' => 1,
            'quantity' => 6,
            'is_weighable' => false,
            'sale_price_gross' => $price,
            'created_at' => now(),
            'updated_at' => now(),
        ] );

        return $id;
    }
}
