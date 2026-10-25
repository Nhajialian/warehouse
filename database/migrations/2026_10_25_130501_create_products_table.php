<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('sku', 64)->unique();                 // کد یکتای کالا
            $table->string('external_id', 64)->nullable()->unique(); // شناسه کالا در فروشگاه (اختیاری)
            $table->string('name', 255);
            $table->text('description')->nullable();
            $table->string('image_url', 500)->nullable();
            $table->decimal('price', 15, 2)->default(0);         // قیمت: DECIMAL، نه float
            $table->foreignId('category_id')->constrained('categories')->restrictOnDelete();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->unsignedInteger('physical_stock')->default(0);  // موجودی فیزیکی (منفی نمی‌شود)
            $table->unsignedInteger('reserved_stock')->default(0);  // موجودی رزروشده (منفی نمی‌شود)
            $table->unsignedInteger('min_stock')->default(0);       // حداقل موجودی
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('is_active');
            $table->index('name');
        });

        // محدودیت‌های دیتابیس: رزرو بیشتر از موجودی فیزیکی ممکن نباشد و قیمت منفی نباشد
        DB::statement('ALTER TABLE products ADD CONSTRAINT chk_products_reserved_le_physical CHECK (reserved_stock <= physical_stock)');
        DB::statement('ALTER TABLE products ADD CONSTRAINT chk_products_price_non_negative CHECK (price >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};