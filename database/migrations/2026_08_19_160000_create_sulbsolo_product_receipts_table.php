<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(
            'sulbsolo_product_receipts',
            function ( Blueprint $table ): void {
                $table->id();
                $table->string( 'batch_reference', 100 );
                $table->foreignId( 'product_id' )
                    ->constrained( 'nexopos_products' )
                    ->cascadeOnDelete();
                $table->string( 'barcode', 64 );
                $table->decimal( 'received_quantity', 15, 5 );
                $table->decimal( 'stock_before', 15, 5 );
                $table->decimal( 'stock_after', 15, 5 );
                $table->json( 'payload' )->nullable();
                $table->timestamps();

                $table->unique(
                    ['batch_reference', 'barcode'],
                    'sulbsolo_receipt_batch_barcode_unique'
                );
            }
        );
    }

    public function down(): void
    {
        Schema::dropIfExists( 'sulbsolo_product_receipts' );
    }
};
