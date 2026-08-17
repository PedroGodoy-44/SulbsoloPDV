<?php

namespace App\Models;

use Database\Factories\ExternalProductMappingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class ExternalProductMapping extends Model
{
    public const CHANNEL_MAIS_DELIVERY = 'mais_delivery';

    public const ENVIRONMENT_SANDBOX = 'sandbox';

    public const ENVIRONMENT_PRODUCTION = 'production';

    /** @use HasFactory<ExternalProductMappingFactory> */
    use HasFactory;

    protected $fillable = [
        'product_id',
        'channel',
        'environment',
        'external_id',
        'external_sku',
        'metadata',
        'last_synced_at',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'last_synced_at' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo( Product::class );
    }
}

