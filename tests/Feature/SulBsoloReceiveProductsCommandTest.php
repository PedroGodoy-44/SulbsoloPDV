<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SulBsoloReceiveProductsCommandTest extends TestCase
{
    private string $batchPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createSchema();
        $this->batchPath = tempnam(
            sys_get_temp_dir(),
            'sulbsolo-receipt-'
        );

        file_put_contents( $this->batchPath, json_encode( [
            'batch_reference' => 'recebimento-teste-01',
            'items' => [[
                'name' => 'ENERGÉTICO BOB 473 ML',
                'category' => 'Energéticos',
                'description' => 'Energético BOB 473 ml',
                'barcode' => '06746',
                'price' => 14.99,
                'received_quantity' => 1,
            ]],
        ], JSON_THROW_ON_ERROR ) );
    }

    protected function tearDown(): void
    {
        if ( isset( $this->batchPath ) && is_file( $this->batchPath ) ) {
            unlink( $this->batchPath );
        }

        Schema::dropIfExists( 'sulbsolo_product_receipts' );
        Schema::dropIfExists( 'nexopos_products_unit_quantities' );
        Schema::dropIfExists( 'nexopos_units' );
        Schema::dropIfExists( 'nexopos_products' );

        parent::tearDown();
    }

    public function test_it_previews_additive_stock_without_writing(): void
    {
        $this->createExistingProduct();

        $this->artisan( 'sulbsolo:receive-products', [
            'path' => $this->batchPath,
        ] )->assertSuccessful();

        $this->assertSame(
            6.0,
            (float) DB::table( 'nexopos_products_unit_quantities' )
                ->value( 'quantity' )
        );
        $this->assertSame(
            0,
            DB::table( 'sulbsolo_product_receipts' )->count()
        );
    }

    public function test_it_keeps_an_applied_batch_idempotent_in_preview(): void
    {
        $productId = $this->createExistingProduct();

        DB::table( 'sulbsolo_product_receipts' )->insert( [
            'batch_reference' => 'recebimento-teste-01',
            'product_id' => $productId,
            'barcode' => '06746',
            'received_quantity' => 1,
            'stock_before' => 6,
            'stock_after' => 7,
            'created_at' => now(),
            'updated_at' => now(),
        ] );

        $this->artisan( 'sulbsolo:receive-products', [
            'path' => $this->batchPath,
        ] )->assertSuccessful();

        $this->assertSame(
            6.0,
            (float) DB::table( 'nexopos_products_unit_quantities' )
                ->value( 'quantity' )
        );
        $this->assertSame(
            1,
            DB::table( 'sulbsolo_product_receipts' )->count()
        );
    }

    private function createSchema(): void
    {
        Schema::dropIfExists( 'sulbsolo_product_receipts' );
        Schema::dropIfExists( 'nexopos_products_unit_quantities' );
        Schema::dropIfExists( 'nexopos_units' );
        Schema::dropIfExists( 'nexopos_products' );

        Schema::create(
            'nexopos_products',
            function ( Blueprint $table ): void {
                $table->id();
                $table->string( 'name' );
                $table->string( 'sku' )->unique();
                $table->string( 'barcode' )->nullable();
                $table->timestamps();
            }
        );
        Schema::create(
            'nexopos_units',
            function ( Blueprint $table ): void {
                $table->id();
                $table->string( 'identifier' );
                $table->boolean( 'base_unit' );
                $table->timestamps();
            }
        );
        Schema::create(
            'nexopos_products_unit_quantities',
            function ( Blueprint $table ): void {
                $table->id();
                $table->unsignedBigInteger( 'product_id' );
                $table->unsignedBigInteger( 'unit_id' );
                $table->string( 'barcode' )->nullable();
                $table->decimal( 'quantity', 15, 5 );
                $table->timestamps();
            }
        );

        $migration = require database_path(
            'migrations/create/2026_08_19_160000_create_sulbsolo_product_receipts_table.php'
        );
        $migration->up();
    }

    private function createExistingProduct(): int
    {
        DB::table( 'nexopos_units' )->insert( [
            'id' => 1,
            'identifier' => 'piece',
            'base_unit' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ] );

        $productId = DB::table( 'nexopos_products' )->insertGetId( [
            'name' => 'ENERGÉTICO BOB 473 ML',
            'sku' => 'SULBSOLO-BOB',
            'barcode' => '06746',
            'created_at' => now(),
            'updated_at' => now(),
        ] );

        DB::table( 'nexopos_products_unit_quantities' )->insert( [
            'product_id' => $productId,
            'unit_id' => 1,
            'barcode' => '06746',
            'quantity' => 6,
            'created_at' => now(),
            'updated_at' => now(),
        ] );

        return $productId;
    }
}
