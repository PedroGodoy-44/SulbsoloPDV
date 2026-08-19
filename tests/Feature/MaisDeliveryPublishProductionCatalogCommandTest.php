<?php

namespace Tests\Feature;

use App\Models\ExternalProductMapping;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MaisDeliveryPublishProductionCatalogCommandTest extends TestCase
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
        Schema::dropIfExists( 'nexopos_products_categories' );

        parent::tearDown();
    }

    public function test_it_runs_as_a_local_dry_run_by_default(): void
    {
        $this->createProduct();

        Http::fake();

        $this->artisan(
            'sulbsolo:mais-delivery:publish-production-catalog'
        )->assertSuccessful();

        Http::assertNothingSent();

        $this->assertSame(
            0,
            ExternalProductMapping::query()->count()
        );
    }

    public function test_it_creates_one_active_batch_and_maps_every_product(): void
    {
        $this->createProduct();
        $this->createProduct(
            id: 2,
            sku: 'SULBSOLO-0002',
            category: 'Energéticos',
            price: 14.99,
            quantity: 7
        );

        Http::fake( [
            self::ENDPOINT => Http::sequence()
                ->push( [
                    'retorno' => 'NOK',
                    'mensagem' => 'Nenhum produto foi encontrado.',
                ], 200 )
                ->push( '', 200 )
                ->push( [
                    [
                        'idCardapio' => '900001',
                        'dsNome' => $this->externalName( 'SULBSOLO-0001' ),
                    ],
                    [
                        'idCardapio' => '900002',
                        'dsNome' => $this->externalName( 'SULBSOLO-0002' ),
                    ],
                ], 200 ),
        ] );

        $this->artisan(
            'sulbsolo:mais-delivery:publish-production-catalog',
            ['--execute' => true]
        )
            ->expectsConfirmation(
                'Cadastrar e mapear 2 produtos ATIVOS na produção?',
                'yes'
            )
            ->assertSuccessful();

        $this->assertSame(
            2,
            ExternalProductMapping::query()
                ->where(
                    'environment',
                    ExternalProductMapping::ENVIRONMENT_PRODUCTION
                )
                ->count()
        );

        $this->assertSame(
            0,
            ExternalProductMapping::query()
                ->where(
                    'environment',
                    ExternalProductMapping::ENVIRONMENT_SANDBOX
                )
                ->count()
        );

        $this->assertSame(
            ['900001', '900002'],
            ExternalProductMapping::query()
                ->orderBy( 'product_id' )
                ->pluck( 'external_id' )
                ->all()
        );

        $operations = [];

        Http::assertSent( function ( Request $request ) use ( &$operations ): bool {
            $operations[] = $request->data()['nrOperacao'];

            return true;
        } );

        $this->assertSame( [5, 9, 5], $operations );

        Http::assertSent( function ( Request $request ): bool {
            if ( $request->data()['nrOperacao'] !== 9 ) {
                return false;
            }

            $products = $request->data()['produtos'];

            return count( $products ) === 2
                && $request->data()['sandBox'] === false
                && $request->data()['idEmpresaIntegrada'] === 789
                && $request->data()['idRestaurante'] === 987
                && $request->hasHeader(
                    'Accesstoken',
                    'production-access-token'
                )
                && $products[0]['dsNome'] === $this->externalName(
                    'SULBSOLO-0001'
                )
                && $products[0]['dsCategoria'] === 'Chicletes'
                && $products[0]['vlItem'] === '25,00'
                && $products[0]['qtEstoque'] === '6'
                && $products[0]['flgAtivo'] === '1'
                && $products[1]['dsNome'] === $this->externalName(
                    'SULBSOLO-0002'
                )
                && $products[1]['dsCategoria'] === 'Energéticos'
                && $products[1]['vlItem'] === '14,99'
                && $products[1]['qtEstoque'] === '7'
                && $products[1]['flgAtivo'] === '1';
        } );
    }

    public function test_it_reconciles_existing_products_without_creating(): void
    {
        $this->createProduct();
        $this->createProduct(
            id: 2,
            sku: 'SULBSOLO-0002'
        );

        Http::fake( [
            self::ENDPOINT => Http::response( [
                [
                    'idCardapio' => '900001',
                    'dsNome' => $this->externalName( 'SULBSOLO-0001' ),
                ],
                [
                    'idCardapio' => '900002',
                    'dsNome' => $this->externalName( 'SULBSOLO-0002' ),
                ],
            ] ),
        ] );

        $this->artisan(
            'sulbsolo:mais-delivery:publish-production-catalog',
            ['--reconcile' => true]
        )
            ->expectsConfirmation(
                'Localizar e mapear 2 produtos ATIVOS na produção?',
                'yes'
            )
            ->assertSuccessful();

        $this->assertSame(
            2,
            ExternalProductMapping::query()->count()
        );

        Http::assertSentCount( 1 );

        Http::assertSent(
            fn ( Request $request ): bool => $request->data()['nrOperacao'] === 5
        );
    }

    public function test_it_does_not_call_the_api_when_every_product_is_mapped(): void
    {
        $firstProductId = $this->createProduct();
        $secondProductId = $this->createProduct(
            id: 2,
            sku: 'SULBSOLO-0002'
        );

        ExternalProductMapping::query()->create( [
            'product_id' => $firstProductId,
            'channel' => ExternalProductMapping::CHANNEL_MAIS_DELIVERY,
            'environment' => ExternalProductMapping::ENVIRONMENT_PRODUCTION,
            'external_id' => '900001',
        ] );

        ExternalProductMapping::query()->create( [
            'product_id' => $secondProductId,
            'channel' => ExternalProductMapping::CHANNEL_MAIS_DELIVERY,
            'environment' => ExternalProductMapping::ENVIRONMENT_PRODUCTION,
            'external_id' => '900002',
        ] );

        Http::fake();

        $this->artisan(
            'sulbsolo:mais-delivery:publish-production-catalog',
            ['--execute' => true]
        )->assertSuccessful();

        Http::assertNothingSent();
    }

    public function test_it_refuses_duplicate_external_names(): void
    {
        $this->createProduct();

        Http::fake( [
            self::ENDPOINT => Http::response( [
                [
                    'idCardapio' => '900001',
                    'dsNome' => $this->externalName( 'SULBSOLO-0001' ),
                ],
                [
                    'idCardapio' => '900002',
                    'dsNome' => $this->externalName( 'SULBSOLO-0001' ),
                ],
            ] ),
        ] );

        $this->artisan(
            'sulbsolo:mais-delivery:publish-production-catalog',
            ['--reconcile' => true]
        )
            ->expectsConfirmation(
                'Localizar e mapear 1 produtos ATIVOS na produção?',
                'yes'
            )
            ->assertFailed();

        $this->assertSame(
            0,
            ExternalProductMapping::query()->count()
        );
    }

    public function test_it_refuses_to_run_without_explicit_production_enablement(): void
    {
        $this->createProduct();

        config()->set( 'services.mais_delivery.production_enabled', false );

        Http::fake();

        $this->artisan(
            'sulbsolo:mais-delivery:publish-production-catalog',
            ['--execute' => true]
        )->assertFailed();

        Http::assertNothingSent();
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
            $table->unsignedBigInteger( 'category_id' );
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
        string $category = 'Chicletes',
        float $price = 25,
        float $quantity = 6
    ): int {
        $categoryId = DB::table( 'nexopos_products_categories' )
            ->where( 'name', $category )
            ->value( 'id' );

        if ( ! $categoryId ) {
            $categoryId = DB::table(
                'nexopos_products_categories'
            )->insertGetId( [
                'name' => $category,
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
            'status' => 'available',
            'stock_management' => 'enabled',
            'description' => 'Produto de teste ' . $id,
            'category_id' => $categoryId,
            'unit_group' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ] );

        DB::table( 'nexopos_products_unit_quantities' )->insert( [
            'product_id' => $id,
            'unit_id' => 1,
            'quantity' => $quantity,
            'is_weighable' => false,
            'sale_price_gross' => $price,
            'created_at' => now(),
            'updated_at' => now(),
        ] );

        return $id;
    }

    private function externalName( string $sku ): string
    {
        return 'Produto ' . (int) substr( $sku, -4 );
    }
}

