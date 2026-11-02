<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->string('path', 500);                              // مسیر فایل در storage (یا یک آدرس کامل)
            $table->unsignedSmallInteger('sort_order')->default(0);   // ترتیب نمایش؛ کمترین = تصویر اصلی
            $table->timestamps();

            $table->index(['product_id', 'sort_order']);
        });

        // اگر کالایی قبلاً image_url داشته، آن را به جدول جدید منتقل می‌کنیم تا چیزی از دست نرود
        $now = now();
        DB::table('products')->whereNotNull('image_url')->orderBy('id')
            ->each(function ($product) use ($now) {
                DB::table('product_images')->insert([
                    'product_id' => $product->id,
                    'path' => $product->image_url,
                    'sort_order' => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            });

        // حالا ستون قدیمی لازم نیست؛ تصویر اصلی = اولین تصویر جدول product_images
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('image_url');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('image_url', 500)->nullable()->after('description');
        });

        Schema::dropIfExists('product_images');
    }
};