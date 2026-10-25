<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_logs', function (Blueprint $table) {
            $table->id();
            // اگر احراز هویت ناموفق باشد، کلاینت شناخته‌شده نداریم، پس nullable است
            $table->foreignId('api_client_id')->nullable()->constrained('api_clients')->restrictOnDelete();
            $table->enum('direction', ['inbound', 'outbound']);  // ورودی (فروشگاه به انبار) یا خروجی (انبار به فروشگاه)
            $table->string('method', 10);
            $table->string('endpoint', 500);
            $table->unsignedSmallInteger('status_code')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->string('error_code', 50)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['api_client_id', 'created_at'], 'idx_apilog_client_date');
            $table->index('status_code');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_logs');
    }
};