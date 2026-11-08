<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_transactions', function (Blueprint $table) {
            // طرف مقابل سند: تأمین‌کننده (ورود)، انبار مقصد (انتقال)، خریدار (فروش حضوری)، واحد مصرف‌کننده (مصرف داخلی)
            // اختیاری است؛ برای ضایعات و اسناد قبلی خالی می‌ماند
            $table->string('counterparty', 150)->nullable()->after('source');

            // برای جستجو و گزارش‌گیری، مثلاً «همه ورودهای یک تأمین‌کننده»
            $table->index('counterparty');
        });
    }

    public function down(): void
    {
        Schema::table('inventory_transactions', function (Blueprint $table) {
            $table->dropIndex(['counterparty']);
            $table->dropColumn('counterparty');
        });
    }
};