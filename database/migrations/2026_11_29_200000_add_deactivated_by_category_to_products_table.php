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
            // true یعنی کالا به خاطر غیرفعال شدن دسته‌اش غیرفعال شده، نه جداگانه
            $table->boolean('deactivated_by_category')->default(false)->after('is_active');
        });

        // دسته‌هایی که از قبل غیرفعال‌اند: کالاهای فعالشان هم غیرفعال می‌شوند
        DB::table('products')
            ->where('is_active', true)
            ->whereIn('category_id', DB::table('categories')->where('is_active', false)->select('id'))
            ->update(['is_active' => false, 'deactivated_by_category' => true, 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('products')->where('deactivated_by_category', true)->update(['is_active' => true]);

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('deactivated_by_category');
        });
    }
};
