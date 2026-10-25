<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->enum('movement_type', ['receipt', 'issue', 'reserve', 'release', 'finalize', 'adjustment']);
            $table->integer('on_hand_change')->default(0);      // تغییر موجودی فیزیکی (می‌تواند منفی باشد)
            $table->integer('reserved_change')->default(0);     // تغییر موجودی رزروشده
            $table->unsignedInteger('on_hand_after');           // موجودی فیزیکی بعد از عملیات
            $table->unsignedInteger('reserved_after');          // موجودی رزروشده بعد از عملیات
            $table->foreignId('inventory_transaction_id')->nullable()->constrained('inventory_transactions')->restrictOnDelete();
            $table->foreignId('stock_reservation_id')->nullable()->constrained('stock_reservations')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('api_client_id')->nullable()->constrained('api_clients')->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();      // فقط created_at؛ ویرایش و حذف نداریم

            $table->index(['product_id', 'created_at'], 'idx_movement_product_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
    }
};