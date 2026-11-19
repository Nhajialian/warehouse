<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * نوآوری پروژه: سامانه هوشمند تأمین موجودی و بات بله.
 *
 *  - stock_alerts : هشدارهای تأمین موجودی (کمبود موجودی و تقاضای ازدست‌رفته)
 *  - bale_messages: صف پیام‌های بله (مثل sync_events؛ اگر بله در دسترس نبود، بعداً دوباره فرستاده می‌شود)
 *  - users        : شناسه گفتگوی بله مدیر انبار و کد یک‌بارمصرف اتصال
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('bale_chat_id', 32)->nullable()->unique()->after('is_active');
            // فقط هش کد ذخیره می‌شود، نه خود کد
            $table->string('bale_link_code', 64)->nullable()->after('bale_chat_id');
            $table->timestamp('bale_link_expires_at')->nullable()->after('bale_link_code');
        });

        Schema::create('stock_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            // low_stock = قابل فروش به حداقل رسید / lost_demand = رزرو فروشگاه به خاطر کمبود رد شد
            $table->enum('type', ['low_stock', 'lost_demand']);
            $table->enum('status', ['open', 'resolved'])->default('open');
            $table->unsignedInteger('hits')->default(1);            // چند بار تکرار شد (برای تقاضای ازدست‌رفته: تعداد درخواست ردشده)
            $table->unsignedInteger('lost_quantity')->default(0);   // مجموع تعدادی که مشتری خواست و نبود
            $table->integer('available_at_alert');                  // موجودی قابل فروش لحظه هشدار
            $table->timestamp('last_seen_at');                      // آخرین تکرار
            $table->timestamp('resolved_at')->nullable();           // زمان رفع (با ورود کالا)
            $table->timestamps();

            $table->index(['product_id', 'type', 'status']);
            $table->index(['status', 'created_at']);
        });

        Schema::create('bale_messages', function (Blueprint $table) {
            $table->id();
            $table->string('chat_id', 32);
            $table->text('text');
            $table->json('reply_markup')->nullable();               // دکمه‌های زیر پیام
            $table->enum('status', ['pending', 'sent', 'failed'])->default('pending');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('last_error')->nullable();
            $table->timestamp('next_retry_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'next_retry_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bale_messages');
        Schema::dropIfExists('stock_alerts');

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['bale_chat_id']);
            $table->dropColumn(['bale_chat_id', 'bale_link_code', 'bale_link_expires_at']);
        });
    }
};
