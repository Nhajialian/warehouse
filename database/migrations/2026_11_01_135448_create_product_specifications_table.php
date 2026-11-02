<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_specifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->string('name', 100);                              // نام ویژگی، مثل «حجم»
            $table->string('value', 255);                             // مقدار، مثل «۱.۵ لیتر»
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['product_id', 'name']);                   // هر ویژگی برای هر کالا یک بار
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_specifications');
    }
};