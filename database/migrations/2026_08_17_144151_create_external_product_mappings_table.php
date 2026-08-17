
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if ( Schema::hasTable( 'external_product_mappings' ) ) {
            return;
        }

        Schema::create( 'external_product_mappings', function ( Blueprint $table ): void {
            $table->id();
            $table->foreignId( 'product_id' )
                ->constrained( 'nexopos_products' )
                ->cascadeOnDelete();
            $table->string( 'channel', 50 );
            $table->string( 'external_id' );
            $table->string( 'external_sku' )->nullable();
            $table->json( 'metadata' )->nullable();
            $table->timestamp( 'last_synced_at' )->nullable();
            $table->timestamps();

            $table->unique(
                ['channel', 'product_id'],
                'external_mapping_channel_product_unique'
            );

            $table->unique(
                ['channel', 'external_id'],
                'external_mapping_channel_external_unique'
            );

            $table->index(
                ['channel', 'external_sku'],
                'external_mapping_channel_sku_index'
            );
        } );
    }

    public function down(): void
    {
        Schema::dropIfExists( 'external_product_mappings' );
    }
};
