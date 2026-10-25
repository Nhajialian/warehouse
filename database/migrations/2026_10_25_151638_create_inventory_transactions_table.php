<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('document_number', 50)->unique();   // شماره سند یکتا
            $table->date('document_date');
            $table->foreignId('transaction_type_id')->constrained('transaction_types')->restrictOnDelete();
            $table->enum('status', ['draft', 'pending_approval', 'approved', 'rejected', 'cancelled'])->default('draft');
            $table->enum('source', ['manual', 'api'])->default('manual');
            // برای سند خروجی که از نهایی‌سازی رزرو ساخته می‌شود. unique یعنی یک رزرو فقط یک سند خروج دارد
            // (جلوگیری از نهایی‌سازی دوباره در سطح دیتابیس)
            $table->foreignId('reservation_id')->nullable()->unique()->constrained('stock_reservations')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index('document_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_transactions');
    }
};