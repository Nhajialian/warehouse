<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transaction_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();          // کد فنی، مثل online_sale
            $table->string('name', 100);                   // نام فارسی
            $table->enum('direction', ['in', 'out']);      // ورود یا خروج (اصلاح هم یکی از این دو می‌شود)
            $table->boolean('requires_approval')->default(false); // آیا تأیید مدیر انبار لازم است؟
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transaction_types');
    }
};