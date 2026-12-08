<?php

namespace Tests\Feature;

use App\Models\ExternalProductMapping;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MaisDeliveryMapSandboxProductCommandTest extends TestCase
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

        Schema::dropIfExists( 'external_product_mappings' );
        Schema::dropIfExists( 'nexopos_products_unit_quantities' );
        Schema::dropIfExists( 'nexopos_units' );
        Schema::dropIfExists( 'nexopos_products' );
        Schema::dropIfExists( 'nexopos_products_categories' );

        Schema::create(
            'nexopos_products_categories',
            function ( Blueprint $table ): void {
                $table->id();
                $table->string( 'name' );
                $table->timestamps();
            }
        );

        Schema::create(
            'nexopos_products',
            function ( Blueprint $table ): void {
                $table->id();
                $table->string( 'name' );
                $table->string( 'sku' )->unique();
                $table->text( 'description' )->nullable();
                $table->string( 'status' );
                $table->unsignedBigInteger( 'category_id' );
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
                $table->decimal( 'quantity', 15, 5 );
                $table->decimal( 'sale_price_gross', 15, 5 );
                $table->timestamps();
            }
        );

        $migration = require database_path(
            'migrations/2026_08_17_144151_create_external_product_mappings_table.php'
        );

        $migration->up();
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

    public function test_it_maps_an_existing_exact_product_without_creating(): void
    {
        $productId = $this->createProduct();

        Http::fake( [
            self::ENDPOINT => Http::response( [
                [
                    'idCardapio' => '900001',
                    'dsNome' => $this->externalName(),
                ],
            ] ),
        ] );

        $this->artisan(
            'sulbsolo:mais-delivery:map-sandbox-product',
            ['product' => (string) $productId]
        )->assertSuccessful();

        $mapping = ExternalProductMapping::query()->firstOrFail();

        $this->assertSame( $productId, $mapping->product_id );
        $this->assertSame( 'mais_delivery', $mapping->channel );
        $this->assertSame( 'sandbox', $mapping->environment );
        $this->assertSame( '900001', $mapping->external_id );
        $this->assertSame( 'SULBSOLO-0001', $mapping->external_sku );
        $this->assertSame(
            $this->externalName(),
            $mapping->metadata['external_name']
        );

        Http::assertSentCount( 1 );

        Http::assertSent(
            fn ( Request $request ): bool => $request->data()['nrOperacao'] === 5
        );
    }

    public function test_it_creates_one_inactive_product_and_maps_it(): void
    {
        $productId = $this->createProduct();

        Http::fake( [
            self::ENDPOINT => Http::sequence()
                ->push( [], 200 )
                ->push( '', 200 )
                ->push( [
                    [
                        'idCardapio' => '900002',
                        'dsNome' => $this->externalName(),
                    ],
                ], 200 ),
        ] );

        $this->artisan(
            'sulbsolo:mais-delivery:map-sandbox-product',
            [
                'product' => (string) $productId,
                '--create' => true,
            ]
        )
            ->expectsConfirmation(
                sprintf(
                    'Cadastrar no sandbox o produto inativo "%s"?',
                    $this->externalName()
                ),
                'yes'
            )
            ->assertSuccessful();

        $mapping = ExternalProductMapping::query()->firstOrFail();

        $this->assertSame( '900002', $mapping->external_id );
        $this->assertSame( $productId, $mapping->product_id );

        $operations = [];

        Http::assertSent(
            function ( Request $request ) use ( &$operations ): bool {
                $operations[] = $request->data()['nrOperacao'];

                return true;
            }
        );

        $this->assertSame( [5, 9, 5], $operations );

        Http::assertSent( function ( Request $request ): bool {
            if ( $request->data()['nrOperacao'] !== 9 ) {
                return false;
            }

            $product = $request->data()['produtos'][0];

            return $product['dsNome'] === $this->externalName()
                && $product['dsCategoria'] === 'Chicletes'
                && $product['dsDescricao'] === 'Produto de teste'
                && $product['vlItem'] === '25,00'
                && $product['qtEstoque'] === '6'
                && $product['flgAtivo'] === '0';
        } );
    }

    public function test_it_does_not_create_without_the_create_option(): void
    {
        $productId = $this->createProduct();

        Http::fake( [
            self::ENDPOINT => Http::response( [], 200 ),
        ] );

        $this->artisan(
            'sulbsolo:mais-delivery:map-sandbox-product',
            ['product' => (string) $productId]
        )->assertFailed();

        $this->assertSame(
            0,
            ExternalProductMapping::query()->count()
        );

        Http::assertSentCount( 1 );

        Http::assertSent(
            fn ( Request $request ): bool => $request->data()['nrOperacao'] === 5
        );
    }

    public function test_it_refuses_to_map_duplicate_exact_names(): void
    {
        $productId = $this->createProduct();

        Http::fake( [
            self::ENDPOINT => Http::response( [
                [
                    'idCardapio' => '900003',
                    'dsNome' => $this->externalName(),
                ],
                [
                    'idCardapio' => '900004',
                    'dsNome' => $this->externalName(),
                ],
            ] ),
        ] );

        $this->artisan(
            'sulbsolo:mais-delivery:map-sandbox-product',
            ['product' => (string) $productId]
        )->assertFailed();

        $this->assertSame(
            0,
            ExternalProductMapping::query()->count()
        );

        Http::assertSentCount( 1 );
    }

    public function test_it_does_not_call_the_api_when_mapping_exists(): void
    {
        $productId = $this->createProduct();

        ExternalProductMapping::query()->create( [
            'product_id' => $productId,
            'channel' => 'mais_delivery',
            'environment' => 'sandbox',
            'external_id' => '900005',
            'external_sku' => 'SULBSOLO-0001',
            'metadata' => [
                'sandbox' => true,
                'external_name' => $this->externalName(),
            ],
        ] );

        Http::fake();

        $this->artisan(
            'sulbsolo:mais-delivery:map-sandbox-product',
            ['product' => (string) $productId]
        )->assertSuccessful();

        $this->assertSame(
            1,
            ExternalProductMapping::query()->count()
        );

        Http::assertNothingSent();
    }

    private function createProduct(): int
    {
        DB::table( 'nexopos_products_categories' )->insert( [
            'id' => 1,
            'name' => 'Chicletes',
            'created_at' => now(),
            'updated_at' => now(),
        ] );
        DB::table( 'nexopos_units' )->insert( [
            'id' => 1,
            'identifier' => 'piece',
            'base_unit' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ] );

        $productId = DB::table( 'nexopos_products' )->insertGetId( [
            'name' => 'Produto local de teste',
            'sku' => 'SULBSOLO-0001',
            'description' => 'Produto de teste',
            'status' => 'available',
            'category_id' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ] );

        DB::table( 'nexopos_products_unit_quantities' )->insert( [
            'product_id' => $productId,
            'unit_id' => 1,
            'quantity' => 6,
            'sale_price_gross' => 25,
            'created_at' => now(),
            'updated_at' => now(),
        ] );

        return $productId;
    }

    private function externalName(): string
    {
        return 'SB-SANDBOX-SULBSOLO-0001';
    }
}
