<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // فقط سیاست ثبت اسناد جدید تغییر می‌کند. اسناد قبلی و موجودی‌ها دست نمی‌خورند.
    public function up(): void
    {
        DB::table('transaction_types')->where('code', 'offline_sale')
            ->update(['requires_approval' => false]);
    }

    public function down(): void
    {
        DB::table('transaction_types')->where('code', 'offline_sale')
            ->update(['requires_approval' => true]);
    }
};
