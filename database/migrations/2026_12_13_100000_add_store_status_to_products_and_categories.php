<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // وضعیت «فعال در فروشگاه»؛ جدا از is_active (فعال بودن در انبار) و فقط برای اطلاع مدیر انبار
        foreach (['products', 'categories'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->boolean('store_is_active')->default(true);
                $table->dateTime('store_status_changed_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['products', 'categories'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn(['store_is_active', 'store_status_changed_at']);
            });
        }
    }
};
