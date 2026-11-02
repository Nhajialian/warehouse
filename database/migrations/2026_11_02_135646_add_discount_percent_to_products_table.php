<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            // درصد تخفیف؛ ۰ یعنی بدون تخفیف. تا وقتی مدیر انبار آن را به ۰ برنگرداند، فعال می‌ماند
            $table->unsignedTinyInteger('discount_percent')->default(0)->after('price');
        });

        // تخفیف فقط بین ۰ تا ۹۹ درصد مجاز است
        DB::statement('ALTER TABLE products ADD CONSTRAINT chk_products_discount_range CHECK (discount_percent <= 99)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE products DROP CHECK chk_products_discount_range');

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('discount_percent');
        });
    }
};