<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('receipts', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('receipt_number')->unique();
            $table->enum('type', ['resto', 'non_resto'])->default('non_resto');
            $table->unsignedTinyInteger('theme_id')->default(0);
            $table->string('store_name');
            $table->text('store_address');
            $table->string('store_phone')->nullable();
            $table->date('receipt_date');
            $table->string('receipt_time', 10);
            $table->string('table_number', 20)->nullable();
            $table->string('cashier_name', 50);
            $table->json('items');
            $table->unsignedBigInteger('subtotal');
            $table->unsignedBigInteger('tax_amount')->default(0);
            $table->unsignedBigInteger('grand_total');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('receipts');
    }
};
