<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('api_client_id')->constrained('api_clients')->restrictOnDelete();
            $table->string('external_order_id', 64);        // شناسه سفارش در فروشگاه
            $table->string('idempotency_key', 100);         // کلید جلوگیری از اجرای تکراری
            $table->enum('status', ['active', 'finalized', 'released', 'expired'])->default('active');
            $table->timestamp('expires_at');                // زمان انقضای رزرو
            $table->timestamp('finalized_at')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->timestamps();

            // یک فروشگاه نمی‌تواند یک کلید را دوبار استفاده کند
            $table->unique(['api_client_id', 'idempotency_key'], 'uq_reservation_client_key');
            $table->index(['api_client_id', 'external_order_id'], 'idx_reservation_order');
            $table->index(['status', 'expires_at'], 'idx_reservation_status_expiry'); // برای پیدا کردن رزروهای منقضی
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_reservations');
    }
};