<?php

namespace App\Console\Commands;

use App\Services\MaisDeliveryClient;
use Illuminate\Console\Command;
use Throwable;

final class SulBsoloListMaisDeliveryProductionProducts extends Command
{
    protected $signature = 'sulbsolo:mais-delivery:list-production-products';

    protected $description = 'Lista produtos do Mais Delivery de produção sem realizar escrita';

    public function handle( MaisDeliveryClient $client ): int
    {
        try {
            $products = $client->listProductionProducts();

            $this->line( json_encode(
                $products,
                JSON_PRETTY_PRINT
                    | JSON_UNESCAPED_SLASHES
                    | JSON_UNESCAPED_UNICODE
                    | JSON_THROW_ON_ERROR
            ) );

            return self::SUCCESS;
        } catch ( Throwable $exception ) {
            $this->error( $exception->getMessage() );

            return self::FAILURE;
        }
    }
}
