<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use LogicException;
use RuntimeException;

final class MaisDeliveryClient
{
    /**
     * @return array<string, mixed>|list<mixed>
     */
    public function listProducts(): array
    {
        $response = $this->request()->post(
            $this->requiredString('endpoint'),
            $this->basePayload(5)
        )->throw();

        $products = $response->json();

        if (! is_array($products)) {
            throw new RuntimeException('A resposta do Mais Delivery não contém JSON válido.');
        }

        return $products;
    }

    private function request(): PendingRequest
    {
        if (! (bool) config('services.mais_delivery.sandbox', true)) {
            throw new LogicException('O cliente Mais Delivery desta etapa está restrito ao sandbox.');
        }

        return Http::acceptJson()
            ->asJson()
            ->withHeaders([
                'Accesstoken' => $this->requiredString('access_token'),
                'Authorization' => 'Basic ' . $this->requiredString('basic_auth'),
            ])
            ->connectTimeout(5)
            ->timeout((int) config('services.mais_delivery.timeout', 15));
    }

    /**
     * @return array{nrOperacao: int, sandBox: true, idEmpresaIntegrada: int, idOrigem: int, idRestaurante: int}
     */
    private function basePayload(int $operation): array
    {
        return [
            'nrOperacao' => $operation,
            'sandBox' => true,
            'idEmpresaIntegrada' => (int) config('services.mais_delivery.company_id', 0),
            'idOrigem' => (int) config('services.mais_delivery.origin_id', 11),
            'idRestaurante' => (int) config('services.mais_delivery.restaurant_id', 0),
        ];
    }

    private function requiredString(string $key): string
    {
        $value = trim((string) config("services.mais_delivery.{$key}", ''));

        if ($value === '') {
            throw new RuntimeException("A configuração services.mais_delivery.{$key} é obrigatória.");
        }

        return $value;
    }
}
