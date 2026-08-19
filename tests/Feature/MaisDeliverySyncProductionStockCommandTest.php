<?php

namespace Tests\Feature;

use App\Models\ExternalProductMapping;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MaisDeliverySyncProductionStockCommandTest extends TestCase
{
    private const ENDPOINT = 'https://production.mais-delivery.test/api';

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
            'production_enabled' => true,
            'production_access_token' => 'production-access-token',
            'production_basic_auth' => 'production-basic-auth',
            'production_company_id' => 789,
            'production_restaurant_id' => 987,
            'production_stock_sync_enabled' => true,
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
            'sulbsolo:mais-delivery:sync-production-stock'
        )->assertSuccessful();

        Http::assertNothingSent();

        $this->assertNull(
            ExternalProductMapping::query()->firstOrFail()->last_synced_at
        );
    }

    public function test_it_sends_and_verifies_every_mapped_stock(): void
    {
        $this->createFixture();
        $this->createFixture(
            id: 2,
            sku: 'SULBSOLO-0002',
            quantity: 7,
            externalId: '4760002'
        );

        Http::fake( [
            self::ENDPOINT => Http::sequence()
                ->push( '', 200 )
                ->push( [
                    [
                        'idCardapio' => '4760001',
                        'qtEstoque' => '6',
                    ],
                    [
                        'idCardapio' => '4760002',
                        'qtEstoque' => '7',
                    ],
                ], 200 ),
        ] );

        $this->artisan(
            'sulbsolo:mais-delivery:sync-production-stock',
            ['--execute' => true]
        )
            ->expectsConfirmation(
                'Enviar e verificar o estoque de 2 produtos na produção?',
                'yes'
            )
            ->assertSuccessful();

        $this->assertSame(
            2,
            ExternalProductMapping::query()
                ->whereNotNull( 'last_synced_at' )
                ->count()
        );

        foreach ( ExternalProductMapping::query()->get() as $mapping ) {
            $this->assertTrue( $mapping->metadata['stock_verified'] );
        }

        $operations = [];

        Http::assertSent( function ( Request $request ) use ( &$operations ): bool {
            $operations[] = $request->data()['nrOperacao'];

            return true;
        } );

        $this->assertSame( [6, 5], $operations );

        Http::assertSent( function ( Request $request ): bool {
            return $request->data()['nrOperacao'] === 6
                && $request->data()['sandBox'] === false
                && $request->data()['idEmpresaIntegrada'] === 789
                && $request->data()['idRestaurante'] === 987
                && $request->hasHeader(
                    'Accesstoken',
                    'production-access-token'
                )
                && $request->data()['produtos'] === [
                    [
                        'idCardapio' => 4760001,
                        'quantidade' => '6',
                    ],
                    [
                        'idCardapio' => 4760002,
                        'quantidade' => '7',
                    ],
                ];
        } );
    }

    public function test_it_can_sync_only_one_product_by_sku(): void
    {
        $this->createFixture();
        $this->createFixture(
            id: 2,
            sku: 'SULBSOLO-0002',
            quantity: 7,
            externalId: '4760002'
        );

        Http::fake( [
            self::ENDPOINT => Http::sequence()
                ->push( '', 200 )
                ->push( [[
                    'idCardapio' => '4760002',
                    'qtEstoque' => '7',
                ]], 200 ),
        ] );

        $this->artisan(
            'sulbsolo:mais-delivery:sync-production-stock',
            [
                'product' => 'SULBSOLO-0002',
                '--execute' => true,
            ]
        )
            ->expectsConfirmation(
                'Enviar e verificar o estoque de 1 produtos na produção?',
                'yes'
            )
            ->assertSuccessful();

        $this->assertNull(
            ExternalProductMapping::query()
                ->where( 'product_id', 1 )
                ->firstOrFail()
                ->last_synced_at
        );
        $this->assertNotNull(
            ExternalProductMapping::query()
                ->where( 'product_id', 2 )
                ->firstOrFail()
                ->last_synced_at
        );
    }

    public function test_it_refuses_any_unmapped_product_in_a_full_sync(): void
    {
        $this->createFixture();
        $this->createFixture(
            id: 2,
            sku: 'SULBSOLO-0002',
            quantity: 7,
            externalId: '4760002',
            createMapping: false
        );

        Http::fake();

        $this->artisan(
            'sulbsolo:mais-delivery:sync-production-stock'
        )->assertFailed();

        Http::assertNothingSent();
    }

    public function test_it_does_not_mark_any_mapping_when_verification_differs(): void
    {
        $this->createFixture();

        Http::fake( [
            self::ENDPOINT => Http::sequence()
                ->push( '', 200 )
                ->push( [[
                    'idCardapio' => '4760001',
                    'qtEstoque' => '5',
                ]], 200 ),
        ] );

        $this->artisan(
            'sulbsolo:mais-delivery:sync-production-stock',
            ['--execute' => true]
        )
            ->expectsConfirmation(
                'Enviar e verificar o estoque de 1 produtos na produção?',
                'yes'
            )
            ->assertFailed();

        $this->assertNull(
            ExternalProductMapping::query()->firstOrFail()->last_synced_at
        );
    }

    public function test_it_refuses_to_run_without_explicit_enablement(): void
    {
        $this->createFixture();

        config()->set(
            'services.mais_delivery.production_enabled',
            false
        );

        Http::fake();

        $this->artisan(
            'sulbsolo:mais-delivery:sync-production-stock'
        )->assertFailed();

        Http::assertNothingSent();
    }

    public function test_scheduled_execution_skips_the_confirmation(): void
    {
        $this->createFixture();

        Http::fake( [
            self::ENDPOINT => Http::sequence()
                ->push( '', 200 )
                ->push( [[
                    'idCardapio' => '4760001',
                    'qtEstoque' => '6',
                ]], 200 ),
        ] );

        $this->artisan(
            'sulbsolo:mais-delivery:sync-production-stock',
            [
                'product' => 'all',
                '--execute' => true,
                '--scheduled' => true,
            ]
        )->assertSuccessful();

        $this->assertNotNull(
            ExternalProductMapping::query()->firstOrFail()->last_synced_at
        );
    }

    public function test_scheduled_execution_requires_the_feature_flag(): void
    {
        $this->createFixture();

        config()->set(
            'services.mais_delivery.production_stock_sync_enabled',
            false
        );

        Http::fake();

        $this->artisan(
            'sulbsolo:mais-delivery:sync-production-stock',
            [
                'product' => 'all',
                '--execute' => true,
                '--scheduled' => true,
            ]
        )->assertFailed();

        Http::assertNothingSent();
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
            'migrations/2026_08_17_144151_create_external_product_mappings_table.php'
        );

        $migration->up();
    }

    private function createFixture(
        int $id = 1,
        string $sku = 'SULBSOLO-0001',
        float $quantity = 6,
        string $externalId = '4760001',
        bool $createMapping = true
    ): void {
        if ( ! DB::table( 'nexopos_units' )->where( 'id', 1 )->exists() ) {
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
        }

        DB::table( 'nexopos_products' )->insert( [
            'id' => $id,
            'name' => 'Produto ' . $id,
            'sku' => $sku,
            'unit_group' => 1,
            'stock_management' => 'enabled',
            'created_at' => now(),
            'updated_at' => now(),
        ] );

        DB::table( 'nexopos_products_unit_quantities' )->insert( [
            'product_id' => $id,
            'unit_id' => 1,
            'quantity' => $quantity,
            'is_weighable' => false,
            'visible' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ] );

        if ( $createMapping ) {
            ExternalProductMapping::query()->create( [
                'product_id' => $id,
                'channel' => ExternalProductMapping::CHANNEL_MAIS_DELIVERY,
                'environment' => ExternalProductMapping::ENVIRONMENT_PRODUCTION,
                'external_id' => $externalId,
                'external_sku' => $sku,
                'metadata' => [
                    'production' => true,
                    'external_name' => 'Produto ' . $id,
                ],
            ] );
        }
    }
}
