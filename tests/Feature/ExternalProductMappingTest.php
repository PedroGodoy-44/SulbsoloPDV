<?php

namespace Tests\Feature;

use App\Models\ExternalProductMapping;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ExternalProductMappingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists( 'external_product_mappings' );
        Schema::dropIfExists( 'nexopos_products' );

        Schema::create( 'nexopos_products', function ( Blueprint $table ): void {
            $table->id();
            $table->string( 'name' );
            $table->string( 'sku' )->unique();
            $table->timestamps();
        } );

        $migration = require database_path(
            'migrations/2026_08_17_144151_create_external_product_mappings_table.php'
        );

        $migration->up();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists( 'external_product_mappings' );
        Schema::dropIfExists( 'nexopos_products' );

        parent::tearDown();
    }

    public function test_it_persists_a_mapping_and_resolves_its_product(): void
    {
        $productId = $this->createProduct();

        $mapping = ExternalProductMapping::create( [
            'product_id' => $productId,
            'channel' => 'mais_delivery',
            'environment' => 'sandbox',
            'external_id' => '2322865',
            'external_sku' => 'SULBSOLO-TEST-0001',
            'metadata' => [
                'origin' => 'automated_test',
            ],
            'last_synced_at' => now(),
        ] );

        $this->assertSame( $productId, $mapping->product->id );
        $this->assertSame(
            'SULBSOLO-TEST-0001',
            $mapping->product->sku
        );
        $this->assertSame(
            ['origin' => 'automated_test'],
            $mapping->metadata
        );
        $this->assertNotNull( $mapping->last_synced_at );
    }

    public function test_it_rejects_two_mappings_for_the_same_channel_and_product(): void
    {
        $productId = $this->createProduct();

        ExternalProductMapping::create( [
            'product_id' => $productId,
            'channel' => 'mais_delivery',
            'environment' => 'sandbox',
            'external_id' => '2322865',
        ] );

        $this->expectException( QueryException::class );

        ExternalProductMapping::create( [
            'product_id' => $productId,
            'channel' => 'mais_delivery',
            'environment' => 'sandbox',
            'external_id' => '2322867',
        ] );
    }

    public function test_it_rejects_the_same_external_id_in_the_same_channel(): void
    {
        $firstProductId = $this->createProduct(
            'SULBSOLO-TEST-0001'
        );

        $secondProductId = $this->createProduct(
            'SULBSOLO-TEST-0002'
        );

        ExternalProductMapping::create( [
            'product_id' => $firstProductId,
            'channel' => 'mais_delivery',
            'environment' => 'sandbox',
            'external_id' => '2322865',
        ] );

        $this->expectException( QueryException::class );

        ExternalProductMapping::create( [
            'product_id' => $secondProductId,
            'channel' => 'mais_delivery',
            'environment' => 'sandbox',
            'external_id' => '2322865',
        ] );
    }

    public function test_it_allows_the_same_product_and_external_id_in_different_environments(): void
    {
        $productId = $this->createProduct();

        ExternalProductMapping::create( [
            'product_id' => $productId,
            'channel' => 'mais_delivery',
            'environment' => 'sandbox',
            'external_id' => '2322865',
        ] );

        ExternalProductMapping::create( [
            'product_id' => $productId,
            'channel' => 'mais_delivery',
            'environment' => 'production',
            'external_id' => '2322865',
        ] );

        $this->assertSame(
            2,
            ExternalProductMapping::query()->count()
        );
    }

    public function test_it_upgrades_legacy_mappings_to_environment_aware_constraints(): void
    {
        Schema::dropIfExists( 'external_product_mappings' );

        Schema::create( 'external_product_mappings', function ( Blueprint $table ): void {
            $table->id();
            $table->foreignId( 'product_id' )
                ->constrained( 'nexopos_products' )
                ->cascadeOnDelete();
            $table->string( 'channel', 50 );
            $table->string( 'external_id' );
            $table->string( 'external_sku' )->nullable();
            $table->json( 'metadata' )->nullable();
            $table->timestamp( 'last_synced_at' )->nullable();
            $table->timestamps();

            $table->unique(
                ['channel', 'product_id'],
                'external_mapping_channel_product_unique'
            );
            $table->unique(
                ['channel', 'external_id'],
                'external_mapping_channel_external_unique'
            );
            $table->index(
                ['channel', 'external_sku'],
                'external_mapping_channel_sku_index'
            );
        } );

        $productId = $this->createProduct();

        DB::table( 'external_product_mappings' )->insert( [
            'product_id' => $productId,
            'channel' => 'mais_delivery',
            'external_id' => '2322865',
            'external_sku' => 'SULBSOLO-TEST-0001',
            'created_at' => now(),
            'updated_at' => now(),
        ] );

        $migration = require database_path(
            'migrations/2026_08_17_163000_add_environment_to_external_product_mappings_table.php'
        );

        $migration->up();

        $this->assertTrue(
            Schema::hasColumn( 'external_product_mappings', 'environment' )
        );
        $this->assertSame(
            'sandbox',
            DB::table( 'external_product_mappings' )->value( 'environment' )
        );

        $indexNames = collect(
            Schema::getIndexes( 'external_product_mappings' )
        )->pluck( 'name' );

        $this->assertContains(
            'external_mapping_channel_environment_product_unique',
            $indexNames
        );
        $this->assertContains(
            'external_mapping_channel_environment_external_unique',
            $indexNames
        );
        $this->assertContains(
            'external_mapping_channel_environment_sku_index',
            $indexNames
        );
        $this->assertNotContains(
            'external_mapping_channel_product_unique',
            $indexNames
        );

        ExternalProductMapping::create( [
            'product_id' => $productId,
            'channel' => 'mais_delivery',
            'environment' => 'production',
            'external_id' => '2322865',
        ] );

        $this->assertSame(
            2,
            ExternalProductMapping::query()->count()
        );
    }

    private function createProduct(
        string $sku = 'SULBSOLO-TEST-0001'
    ): int {
        return DB::table( 'nexopos_products' )->insertGetId( [
            'name' => 'Produto de teste',
            'sku' => $sku,
            'created_at' => now(),
            'updated_at' => now(),
        ] );
    }
}
