<?php

namespace Tests\Feature;

use App\Models\ExternalProductMapping;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MaisDeliverySyncStockCommandTest extends TestCase
{
    private const ENDPOINT = 'https://sandbox.mais-delivery.test/api';

    protected function setUp(): void
    {
        parent::setUp();

        config()->set( 'services.mais_delivery', [
            'endpoint' => self::ENDPOINT,
            'access_token' => 'sandbox-access-token',
            'basic_auth' => 'sandbox-basic-auth',
            'sandbox' => true,
            'company_id' => 123,
            'restaurant_id' => 456,
            'origin_id' => 11,
            'timeout' => 15,
        ] );

        Http::preventStrayRequests();

        $this->createSchema();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists( 'external_product_mappings' );
        Schema::dropIfExists( 'nexopos_products_unit_quantities' );
        Schema::dropIfExists( 'nexopos_units' );
        Schema::dropIfExists( 'nexopos_products' );

        parent::tearDown();
    }

    public function test_it_runs_as_dry_run_by_default(): void
    {
        $this->createFixture();
        Http::fake();

        $this->artisan(
            'sulbsolo:mais-delivery:sync-stock',
            ['product' => '1']
        )->assertSuccessful();

        $this->assertNull(
            ExternalProductMapping::query()->firstOrFail()->last_synced_at
        );

        Http::assertNothingSent();
    }

    public function test_it_sends_and_verifies_the_base_unit_stock(): void
    {
        $this->createFixture();

        Http::fake( [
            self::ENDPOINT => Http::sequence()
                ->push( '', 200 )
                ->push( [[
                    'idCardapio' => '4757167',
                    'dsNome' => 'SB-SANDBOX-SULBSOLO-0001',
                    'qtEstoque' => '6',
                ]], 200 ),
        ] );

        $this->artisan(
            'sulbsolo:mais-delivery:sync-stock',
            [
                'product' => '1',
                '--execute' => true,
            ]
        )
            ->expectsConfirmation(
                'Enviar o estoque 6 do produto SULBSOLO-0001 para o idCardapio 4757167?',
                'yes'
            )
            ->assertSuccessful();

        $mapping = ExternalProductMapping::query()->firstOrFail();

        $this->assertNotNull( $mapping->last_synced_at );
        $this->assertSame( '6', $mapping->metadata['last_stock'] );
        $this->assertTrue( $mapping->metadata['stock_verified'] );

        $operations = [];

        Http::assertSent( function ( Request $request ) use ( &$operations ): bool {
            $operations[] = $request->data()['nrOperacao'];

            return true;
        } );

        $this->assertSame( [6, 5], $operations );

        Http::assertSent( function ( Request $request ): bool {
            return $request->data()['nrOperacao'] === 6
                && $request->data()['produtos'] === [[
                    'idCardapio' => 4757167,
                    'quantidade' => '6',
                ]];
        } );
    }

    public function test_it_refuses_a_product_without_mapping(): void
    {
        $this->createFixture( createMapping: false );
        Http::fake();

        $this->artisan(
            'sulbsolo:mais-delivery:sync-stock',
            ['product' => '1']
        )->assertFailed();

        Http::assertNothingSent();
    }

    public function test_it_uses_only_the_base_unit_stock(): void
    {
        $this->createFixture();

        DB::table( 'nexopos_units' )->insert( [
            'id' => 2,
            'name' => 'Box',
            'identifier' => 'box',
            'group_id' => 1,
            'value' => 12,
            'base_unit' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ] );

        DB::table( 'nexopos_products_unit_quantities' )->insert( [
            'product_id' => 1,
            'unit_id' => 2,
            'quantity' => 99,
            'is_weighable' => false,
            'visible' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ] );

        Http::fake( [
            self::ENDPOINT => Http::sequence()
                ->push( '', 200 )
                ->push( [[
                    'idCardapio' => '4757167',
                    'qtEstoque' => '6',
                ]], 200 ),
        ] );

        $this->artisan(
            'sulbsolo:mais-delivery:sync-stock',
            [
                'product' => '1',
                '--execute' => true,
            ]
        )
            ->expectsConfirmation(
                'Enviar o estoque 6 do produto SULBSOLO-0001 para o idCardapio 4757167?',
                'yes'
            )
            ->assertSuccessful();

        Http::assertSent( function ( Request $request ): bool {
            return $request->data()['nrOperacao'] !== 6
                || $request->data()['produtos'][0]['quantidade'] === '6';
        } );
    }

    public function test_it_does_not_mark_a_mismatched_stock_as_synced(): void
    {
        $this->createFixture();

        Http::fake( [
            self::ENDPOINT => Http::sequence()
                ->push( '', 200 )
                ->push( [[
                    'idCardapio' => '4757167',
                    'qtEstoque' => '5',
                ]], 200 ),
        ] );

        $this->artisan(
            'sulbsolo:mais-delivery:sync-stock',
            [
                'product' => '1',
                '--execute' => true,
            ]
        )
            ->expectsConfirmation(
                'Enviar o estoque 6 do produto SULBSOLO-0001 para o idCardapio 4757167?',
                'yes'
            )
            ->assertFailed();

        $this->assertNull(
            ExternalProductMapping::query()->firstOrFail()->last_synced_at
        );
    }

    private function createSchema(): void
    {
        Schema::dropIfExists( 'external_product_mappings' );
        Schema::dropIfExists( 'nexopos_products_unit_quantities' );
        Schema::dropIfExists( 'nexopos_units' );
        Schema::dropIfExists( 'nexopos_products' );

        Schema::create( 'nexopos_products', function ( Blueprint $table ): void {
            $table->id();
            $table->string( 'name' );
            $table->string( 'sku' )->unique();
            $table->unsignedBigInteger( 'unit_group' );
            $table->string( 'stock_management' );
            $table->timestamps();
        } );

        Schema::create( 'nexopos_units', function ( Blueprint $table ): void {
            $table->id();
            $table->string( 'name' );
            $table->string( 'identifier' );
            $table->unsignedBigInteger( 'group_id' );
            $table->decimal( 'value', 10, 5 );
            $table->boolean( 'base_unit' );
            $table->timestamps();
        } );

        Schema::create( 'nexopos_products_unit_quantities', function ( Blueprint $table ): void {
            $table->id();
            $table->unsignedBigInteger( 'product_id' );
            $table->unsignedBigInteger( 'unit_id' );
            $table->decimal( 'quantity', 15, 5 );
            $table->boolean( 'is_weighable' )->default( false );
            $table->boolean( 'visible' )->default( true );
            $table->timestamps();
        } );

        $migration = require database_path(
            'migrations/create/2026_08_17_144151_create_external_product_mappings_table.php'
        );

        $migration->up();
    }

    private function createFixture( bool $createMapping = true ): void
    {
        DB::table( 'nexopos_products' )->insert( [
            'id' => 1,
            'name' => 'CINZEIRO PSICODÉLICO GLASS ASHTRAYS',
            'sku' => 'SULBSOLO-0001',
            'unit_group' => 1,
            'stock_management' => 'enabled',
            'created_at' => now(),
            'updated_at' => now(),
        ] );

        DB::table( 'nexopos_units' )->insert( [
            'id' => 1,
            'name' => 'Piece',
            'identifier' => 'piece',
            'group_id' => 1,
            'value' => 1,
            'base_unit' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ] );

        DB::table( 'nexopos_products_unit_quantities' )->insert( [
            'product_id' => 1,
            'unit_id' => 1,
            'quantity' => 6,
            'is_weighable' => false,
            'visible' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ] );

        if ( $createMapping ) {
            ExternalProductMapping::query()->create( [
                'product_id' => 1,
                'channel' => 'mais_delivery',
                'environment' => 'sandbox',
                'external_id' => '4757167',
                'external_sku' => 'SULBSOLO-0001',
                'metadata' => [
                    'sandbox' => true,
                    'external_name' => 'SB-SANDBOX-SULBSOLO-0001',
                ],
            ] );
        }
    }
}
