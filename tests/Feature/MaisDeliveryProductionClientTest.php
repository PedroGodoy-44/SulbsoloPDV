<?php

namespace Tests\Feature;

use App\Services\MaisDeliveryClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use LogicException;
use RuntimeException;
use Tests\TestCase;

class MaisDeliveryProductionClientTest extends TestCase
{
    private const ENDPOINT = 'https://mais-delivery.test/api';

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
    }

    public function test_it_lists_production_products_with_separate_credentials(): void
    {
        $expected = [
            [
                'idCardapio' => '900001',
                'dsNome' => 'Produto em produção',
            ],
        ];

        Http::fake( [
            self::ENDPOINT => Http::response( $expected ),
        ] );

        $products = app(
            MaisDeliveryClient::class
        )->listProductionProducts();

        $this->assertSame( $expected, $products );

        Http::assertSent( function ( Request $request ): bool {
            return $request->url() === self::ENDPOINT
                && $request->method() === 'POST'
                && $request->hasHeader(
                    'Accesstoken',
                    'production-access-token'
                )
                && $request->hasHeader(
                    'Authorization',
                    'Basic production-basic-auth'
                )
                && $request->data() === [
                    'nrOperacao' => 5,
                    'sandBox' => false,
                    'idEmpresaIntegrada' => 789,
                    'idOrigem' => 11,
                    'idRestaurante' => 987,
                ];
        } );
    }

    public function test_it_refuses_production_without_explicit_enablement(): void
    {
        config()->set(
            'services.mais_delivery.production_enabled',
            false
        );

        try {
            app(
                MaisDeliveryClient::class
            )->listProductionProducts();

            $this->fail(
                'O cliente deveria exigir habilitação explícita da produção.'
            );
        } catch ( LogicException $exception ) {
            $this->assertStringContainsString(
                'não foi habilitado explicitamente',
                $exception->getMessage()
            );
        }

        Http::assertNothingSent();
    }

    public function test_it_creates_active_products_in_production(): void
    {
        Http::fake( [
            self::ENDPOINT => Http::response( '', 200 ),
        ] );

        app( MaisDeliveryClient::class )->createProductionProducts( [
            [
                'dsNome' => 'Produto em produção',
                'dsCategoria' => 'Categoria',
                'dsDescricao' => 'Descrição',
                'vlItem' => '25,00',
                'qtEstoque' => '6',
                'flgAtivo' => '1',
            ],
        ] );

        Http::assertSent( function ( Request $request ): bool {
            return $request->hasHeader(
                'Accesstoken',
                'production-access-token'
            )
                && $request->hasHeader(
                    'Authorization',
                    'Basic production-basic-auth'
                )
                && $request->data() === [
                    'nrOperacao' => 9,
                    'sandBox' => false,
                    'idEmpresaIntegrada' => 789,
                    'idOrigem' => 11,
                    'idRestaurante' => 987,
                    'produtos' => [[
                        'dsNome' => 'Produto em produção',
                        'dsCategoria' => 'Categoria',
                        'dsDescricao' => 'Descrição',
                        'vlItem' => '25,00',
                        'qtEstoque' => '6',
                        'flgAtivo' => '1',
                    ]],
                ];
        } );
    }

    public function test_it_rejects_a_production_business_error(): void
    {
        Http::fake( [
            self::ENDPOINT => Http::response( [
                'retorno' => 'NOK',
                'mensagem' => 'Cadastro recusado.',
            ] ),
        ] );

        $this->expectException( RuntimeException::class );
        $this->expectExceptionMessage( 'Cadastro recusado.' );

        app( MaisDeliveryClient::class )->createProductionProducts( [
            [
                'dsNome' => 'Produto em produção',
                'dsCategoria' => 'Categoria',
                'dsDescricao' => 'Descrição',
                'vlItem' => '25,00',
                'qtEstoque' => '6',
                'flgAtivo' => '1',
            ],
        ] );
    }

    public function test_it_updates_production_stock(): void
    {
        Http::fake( [
            self::ENDPOINT => Http::response( '', 200 ),
        ] );

        app( MaisDeliveryClient::class )->updateProductionStock( [
            [
                'idCardapio' => '4760001',
                'quantidade' => '6',
            ],
        ] );

        Http::assertSent( function ( Request $request ): bool {
            return $request->hasHeader(
                'Accesstoken',
                'production-access-token'
            )
                && $request->data() === [
                    'nrOperacao' => 6,
                    'sandBox' => false,
                    'idEmpresaIntegrada' => 789,
                    'idOrigem' => 11,
                    'idRestaurante' => 987,
                    'produtos' => [[
                        'idCardapio' => 4760001,
                        'quantidade' => '6',
                    ]],
                ];
        } );
    }

    public function test_sandbox_methods_keep_using_sandbox_credentials(): void
    {
        Http::fake( [
            self::ENDPOINT => Http::response( [] ),
        ] );

        app( MaisDeliveryClient::class )->listProducts();

        Http::assertSent( function ( Request $request ): bool {
            return $request->hasHeader(
                'Accesstoken',
                'sandbox-access-token'
            )
                && $request->data()['sandBox'] === true
                && $request->data()['idEmpresaIntegrada'] === 123
                && $request->data()['idRestaurante'] === 456;
        } );
    }
}
