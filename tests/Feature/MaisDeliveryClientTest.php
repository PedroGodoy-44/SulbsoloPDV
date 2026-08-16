<?php

namespace Tests\Feature;

use App\Services\MaisDeliveryClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use LogicException;
use Tests\TestCase;

class MaisDeliveryClientTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.mais_delivery', [
            'endpoint' => 'https://sandbox.mais-delivery.test/api',
            'access_token' => 'sandbox-access-token',
            'basic_auth' => 'sandbox-basic-auth',
            'sandbox' => true,
            'company_id' => 123,
            'restaurant_id' => 456,
            'origin_id' => 11,
            'timeout' => 15,
        ]);

        Http::preventStrayRequests();
    }

    public function test_it_lists_products_with_the_sandbox_payload_and_credentials(): void
    {
        $expected = [
            'produtos' => [
                ['idCardapio' => 2322865, 'nome' => 'Produto de teste'],
            ],
        ];

        Http::fake([
            'https://sandbox.mais-delivery.test/api' => Http::response($expected),
        ]);

        $products = app(MaisDeliveryClient::class)->listProducts();

        $this->assertSame($expected, $products);

        Http::assertSent(function (Request $request): bool {
            return $request->url() === 'https://sandbox.mais-delivery.test/api'
                && $request->method() === 'POST'
                && $request->hasHeader('Accesstoken', 'sandbox-access-token')
                && $request->hasHeader('Authorization', 'Basic sandbox-basic-auth')
                && $request->data() === [
                    'nrOperacao' => 5,
                    'sandBox' => true,
                    'idEmpresaIntegrada' => 123,
                    'idOrigem' => 11,
                    'idRestaurante' => 456,
                ];
        });
    }

    public function test_it_refuses_to_call_production(): void
    {
        config()->set('services.mais_delivery.sandbox', false);

        try {
            app(MaisDeliveryClient::class)->listProducts();
            $this->fail('O cliente deveria recusar uma configuração de produção.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('restrito ao sandbox', $exception->getMessage());
        }

        Http::assertNothingSent();
    }
}
