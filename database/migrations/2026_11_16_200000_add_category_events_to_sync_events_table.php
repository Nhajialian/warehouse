<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * دو نوع رویداد جدید برای وب‌هوک: ساخته شدن و تغییر دسته‌بندی.
 * قبلاً تغییر دسته فقط از طریق کالاهایش خبر داده می‌شد؛ پس دسته بدون کالا هرگز به فروشگاه نمی‌رسید.
 */
return new class extends Migration
{
    private const OLD = ['product_created', 'product_updated', 'stock_changed'];

    private const NEW = ['product_created', 'product_updated', 'stock_changed', 'category_created', 'category_updated'];

    public function up(): void
    {
        Schema::table('sync_events', function (Blueprint $table) {
            $table->enum('event_type', self::NEW)->change();
        });
    }

    public function down(): void
    {
        Schema::table('sync_events', function (Blueprint $table) {
            $table->enum('event_type', self::OLD)->change();
        });
    }
};
