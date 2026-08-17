<?php

namespace Tests\Feature;

use App\Services\MaisDeliveryClient;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Tests\TestCase;

class MaisDeliveryCreateProductsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set( 'services.mais_delivery', [
            'endpoint' => 'https://sandbox.mais-delivery.test/api',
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

    public function test_it_creates_products_using_operation_nine(): void
    {
        Http::fake( [
            'https://sandbox.mais-delivery.test/api' => Http::response(
                '',
                200
            ),
        ] );

        $product = [
            'dsNome' => ' SB-SANDBOX-SULBSOLO-0001-TESTE ',
            'dsCategoria' => ' INTEGRACAO SULBSOLO ',
            'dsDescricao' => ' Produto inativo para teste ',
            'vlItem' => '0,01',
            'qtEstoque' => 0,
            'flgAtivo' => 0,
        ];

        app( MaisDeliveryClient::class )->createProducts( [$product] );

        Http::assertSent( function ( Request $request ): bool {
            return $request->url()
                === 'https://sandbox.mais-delivery.test/api'
                && $request->method() === 'POST'
                && $request->hasHeader(
                    'Accesstoken',
                    'sandbox-access-token'
                )
                && $request->hasHeader(
                    'Authorization',
                    'Basic sandbox-basic-auth'
                )
                && $request->data() === [
                    'nrOperacao' => 9,
                    'sandBox' => true,
                    'idEmpresaIntegrada' => 123,
                    'idOrigem' => 11,
                    'idRestaurante' => 456,
                    'produtos' => [
                        [
                            'dsNome' => 'SB-SANDBOX-SULBSOLO-0001-TESTE',
                            'dsCategoria' => 'INTEGRACAO SULBSOLO',
                            'dsDescricao' => 'Produto inativo para teste',
                            'vlItem' => '0,01',
                            'qtEstoque' => '0',
                            'flgAtivo' => '0',
                        ],
                    ],
                ];
        } );

        Http::assertSentCount( 1 );
    }

    public function test_it_accepts_an_empty_success_response(): void
    {
        Http::fake( [
            'https://sandbox.mais-delivery.test/api' => Http::response(
                '',
                204
            ),
        ] );

        app( MaisDeliveryClient::class )->createProducts( [
            $this->validProduct(),
        ] );

        Http::assertSentCount( 1 );
    }

    public function test_it_rejects_an_empty_batch(): void
    {
        try {
            app( MaisDeliveryClient::class )->createProducts( [] );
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
            app( MaisDeliveryClient::class )->createProducts(
                array_fill( 0, 501, $this->validProduct() )
            );

            $this->fail(
                'O cliente deveria recusar mais de 500 produtos.'
            );
        } catch ( InvalidArgumentException $exception ) {
            $this->assertStringContainsString(
                'no máximo 500',
                $exception->getMessage()
            );
        }

        Http::assertNothingSent();
    }

    public function test_it_rejects_a_price_outside_brazilian_format(): void
    {
        $product = $this->validProduct();
        $product['vlItem'] = '10.00';

        try {
            app( MaisDeliveryClient::class )->createProducts( [
                $product,
            ] );

            $this->fail(
                'O cliente deveria recusar um preço inválido.'
            );
        } catch ( InvalidArgumentException $exception ) {
            $this->assertStringContainsString(
                'formato brasileiro',
                $exception->getMessage()
            );
        }

        Http::assertNothingSent();
    }

    public function test_it_rejects_an_invalid_active_flag(): void
    {
        $product = $this->validProduct();
        $product['flgAtivo'] = 2;

        try {
            app( MaisDeliveryClient::class )->createProducts( [
                $product,
            ] );

            $this->fail(
                'O cliente deveria recusar um status inválido.'
            );
        } catch ( InvalidArgumentException $exception ) {
            $this->assertStringContainsString(
                'deve ser 0 ou 1',
                $exception->getMessage()
            );
        }

        Http::assertNothingSent();
    }

    public function test_it_does_not_retry_a_failed_creation(): void
    {
        Http::fake( [
            'https://sandbox.mais-delivery.test/api' => Http::response(
                '',
                500
            ),
        ] );

        try {
            app( MaisDeliveryClient::class )->createProducts( [
                $this->validProduct(),
            ] );

            $this->fail(
                'O cliente deveria propagar a falha HTTP.'
            );
        } catch ( RequestException $exception ) {
            $this->assertSame(
                500,
                $exception->response->status()
            );
        }

        Http::assertSentCount( 1 );
    }

    /**
     * @return array{
     *     dsNome: string,
     *     dsCategoria: string,
     *     dsDescricao: string,
     *     vlItem: string,
     *     qtEstoque: string,
     *     flgAtivo: string
     * }
     */
    private function validProduct(): array
    {
        return [
            'dsNome' => 'SB-SANDBOX-SULBSOLO-0001-TESTE',
            'dsCategoria' => 'INTEGRACAO SULBSOLO',
            'dsDescricao' => 'Produto inativo para teste',
            'vlItem' => '0,01',
            'qtEstoque' => '0',
            'flgAtivo' => '0',
        ];
    }
}
