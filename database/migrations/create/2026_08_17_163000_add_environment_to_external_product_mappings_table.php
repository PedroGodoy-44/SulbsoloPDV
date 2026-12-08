<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (
            ! Schema::hasTable( 'external_product_mappings' )
            || Schema::hasColumn( 'external_product_mappings', 'environment' )
        ) {
            return;
        }

        Schema::table( 'external_product_mappings', function ( Blueprint $table ): void {
            $table->dropUnique( 'external_mapping_channel_product_unique' );
            $table->dropUnique( 'external_mapping_channel_external_unique' );
            $table->dropIndex( 'external_mapping_channel_sku_index' );
        } );

        Schema::table( 'external_product_mappings', function ( Blueprint $table ): void {
            $table->string( 'environment', 20 )
                ->default( 'sandbox' )
                ->after( 'channel' );

            $table->unique(
                ['channel', 'environment', 'product_id'],
                'external_mapping_channel_environment_product_unique'
            );

            $table->unique(
                ['channel', 'environment', 'external_id'],
                'external_mapping_channel_environment_external_unique'
            );

            $table->index(
                ['channel', 'environment', 'external_sku'],
                'external_mapping_channel_environment_sku_index'
            );
        } );
    }

    public function down(): void
    {
        if (
            ! Schema::hasTable( 'external_product_mappings' )
            || ! Schema::hasColumn( 'external_product_mappings', 'environment' )
        ) {
            return;
        }

        Schema::table( 'external_product_mappings', function ( Blueprint $table ): void {
            $table->dropUnique(
                'external_mapping_channel_environment_product_unique'
            );
            $table->dropUnique(
                'external_mapping_channel_environment_external_unique'
            );
            $table->dropIndex(
                'external_mapping_channel_environment_sku_index'
            );
        } );

        Schema::table( 'external_product_mappings', function ( Blueprint $table ): void {
            $table->dropColumn( 'environment' );
        } );

        Schema::table( 'external_product_mappings', function ( Blueprint $table ): void {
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
};
