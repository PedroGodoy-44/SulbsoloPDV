<?php

namespace App\Console\Commands;

use App\Services\MaisDeliveryClient;
use Illuminate\Console\Command;
use Throwable;

final class SulBsoloListMaisDeliveryProducts extends Command
{
    protected $signature = 'sulbsolo:mais-delivery:list-products';

    protected $description = 'Lista produtos do Mais Delivery usando somente o sandbox de staging';

    public function handle(MaisDeliveryClient $client): int
    {
        try {
            $products = $client->listProducts();

            $this->line(json_encode(
                $products,
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
            ));

            return self::SUCCESS;
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }
}
