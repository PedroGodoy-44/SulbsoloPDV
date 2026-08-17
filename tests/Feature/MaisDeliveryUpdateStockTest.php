<?php

namespace Tests\Feature;

use App\Services\MaisDeliveryClient;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Tests\TestCase;

class MaisDeliveryUpdateStockTest extends TestCase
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
    }

    public function test_it_updates_stock_using_operation_six(): void
    {
        Http::fake( [
            self::ENDPOINT => Http::response( '', 200 ),
        ] );

        app( MaisDeliveryClient::class )->updateStock( [
            [
                'idCardapio' => '4757167',
                'quantidade' => 6,
            ],
        ] );

        Http::assertSent( function ( Request $request ): bool {
            return $request->url() === self::ENDPOINT
                && $request->method() === 'POST'
                && $request->hasHeader( 'Accesstoken', 'sandbox-access-token' )
                && $request->hasHeader( 'Authorization', 'Basic sandbox-basic-auth' )
                && $request->data() === [
                    'nrOperacao' => 6,
                    'sandBox' => true,
                    'idEmpresaIntegrada' => 123,
                    'idOrigem' => 11,
                    'idRestaurante' => 456,
                    'produtos' => [
                        [
                            'idCardapio' => 4757167,
                            'quantidade' => '6',
                        ],
                    ],
                ];
        } );

        Http::assertSentCount( 1 );
    }

    public function test_it_accepts_an_empty_success_response(): void
    {
        Http::fake( [
            self::ENDPOINT => Http::response( '', 204 ),
        ] );

        app( MaisDeliveryClient::class )->updateStock( [
            $this->validStockUpdate(),
        ] );

        Http::assertSentCount( 1 );
    }

    public function test_it_rejects_an_empty_batch(): void
    {
        try {
            app( MaisDeliveryClient::class )->updateStock( [] );
            $this->fail( 'O cliente deveria recusar um lote vazio.' );
        } catch ( InvalidArgumentException $exception ) {
            $this->assertStringContainsString(
                'pelo menos um produto',
                $exception->getMessage()
            );
        }

        Http::assertNothingSent();
    }

    public function test_it_rejects_more_than_five_hundred_products(): void
    {
        try {
            app( MaisDeliveryClient::class )->updateStock(
                array_fill( 0, 501, $this->validStockUpdate() )
            );

            $this->fail( 'O cliente deveria recusar mais de 500 produtos.' );
        } catch ( InvalidArgumentException $exception ) {
            $this->assertStringContainsString(
                'no máximo 500',
                $exception->getMessage()
            );
        }

        Http::assertNothingSent();
    }

    public function test_it_rejects_an_invalid_external_id(): void
    {
        $product = $this->validStockUpdate();
        $product['idCardapio'] = 'invalid';

        try {
            app( MaisDeliveryClient::class )->updateStock( [$product] );
            $this->fail( 'O cliente deveria recusar um idCardapio inválido.' );
        } catch ( InvalidArgumentException $exception ) {
            $this->assertStringContainsString(
                'número positivo',
                $exception->getMessage()
            );
        }

        Http::assertNothingSent();
    }

    public function test_it_rejects_a_negative_quantity(): void
    {
        $product = $this->validStockUpdate();
        $product['quantidade'] = -1;

        try {
            app( MaisDeliveryClient::class )->updateStock( [$product] );
            $this->fail( 'O cliente deveria recusar uma quantidade negativa.' );
        } catch ( InvalidArgumentException $exception ) {
            $this->assertStringContainsString(
                'zero ou um número positivo',
                $exception->getMessage()
            );
        }

        Http::assertNothingSent();
    }

    public function test_it_does_not_retry_a_failed_update(): void
    {
        Http::fake( [
            self::ENDPOINT => Http::response( '', 500 ),
        ] );

        try {
            app( MaisDeliveryClient::class )->updateStock( [
                $this->validStockUpdate(),
            ] );

            $this->fail( 'O cliente deveria propagar a falha HTTP.' );
        } catch ( RequestException $exception ) {
            $this->assertSame( 500, $exception->response->status() );
        }

        Http::assertSentCount( 1 );
    }

    /**
     * @return array{idCardapio: string, quantidade: string}
     */
    private function validStockUpdate(): array
    {
        return [
            'idCardapio' => '4757167',
            'quantidade' => '6',
        ];
    }
}
