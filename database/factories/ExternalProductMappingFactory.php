<?php

namespace Database\Factories;

use App\Models\ExternalProductMapping;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ExternalProductMapping>
 */
class ExternalProductMappingFactory extends Factory
{
    protected $model = ExternalProductMapping::class;

    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'channel' => 'mais_delivery',
            'environment' => 'sandbox',
            'external_id' => (string) fake()
                ->unique()
                ->numberBetween( 1_000_000, 9_999_999 ),
            'external_sku' => fake()
                ->optional()
                ->bothify( 'SULBSOLO-####' ),
            'metadata' => null,
            'last_synced_at' => null,
        ];
    }
}

