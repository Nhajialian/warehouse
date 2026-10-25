<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sync_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('api_client_id')->constrained('api_clients')->restrictOnDelete();
            $table->enum('event_type', ['product_created', 'product_updated', 'stock_changed']);
            $table->foreignId('product_id')->nullable()->constrained('products')->restrictOnDelete();
            $table->json('payload');                              // داده‌ای که به فروشگاه ارسال می‌شود
            $table->enum('status', ['pending', 'sent', 'failed'])->default('pending');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamp('next_retry_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'next_retry_at'], 'idx_sync_status_retry');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_events');
    }
};