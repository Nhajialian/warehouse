<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_clients', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();          // مثلاً: online-store
            $table->char('token_hash', 64)->unique();       // هش SHA-256 توکن (خود توکن هرگز ذخیره نمی‌شود)
            $table->string('webhook_url', 500)->nullable(); // آدرس API فروشگاه برای ارسال تغییرات
            $table->text('webhook_token')->nullable();      // توکن فروشگاه (در Laravel رمزنگاری می‌شود)
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_clients');
    }
};