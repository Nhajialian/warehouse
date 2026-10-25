<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_reservation_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_reservation_id')->constrained('stock_reservations')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->unsignedInteger('quantity');            // تعداد رزروشده
            $table->timestamps();

            // یک کالا در یک رزرو فقط یک‌بار می‌آید
            $table->unique(['stock_reservation_id', 'product_id'], 'uq_reservation_product');
        });

        DB::statement('ALTER TABLE stock_reservation_items ADD CONSTRAINT chk_reservation_item_qty_positive CHECK (quantity > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_reservation_items');
    }
};