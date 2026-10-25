<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id();                              // کلید اصلی (عدد خودافزا)
            $table->string('name', 50)->unique();      // نام فنی نقش، مثل warehouse_manager (تکراری نباشد)
            $table->string('title', 100);              // عنوان فارسی برای نمایش
            $table->boolean('is_active')->default(true);
            $table->timestamps();                      // created_at و updated_at
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('roles');
    }
};