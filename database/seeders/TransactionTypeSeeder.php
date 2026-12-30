<?php

namespace Database\Seeders;

use App\Models\TransactionType;
use Illuminate\Database\Seeder;

class TransactionTypeSeeder extends Seeder
{
    public function run(): void
    {
        $types = [
            ['code' => 'purchase_receipt',    'name' => 'ورود کالا (رسید)',     'direction' => 'in',  'requires_approval' => true],
            ['code' => 'online_sale',         'name' => 'فروش اینترنتی',        'direction' => 'out', 'requires_approval' => false],
            ['code' => 'offline_sale',        'name' => 'فروش حضوری',           'direction' => 'out', 'requires_approval' => false],
            ['code' => 'internal_use',        'name' => 'مصرف داخلی',           'direction' => 'out', 'requires_approval' => true],
            ['code' => 'damage',              'name' => 'آسیب‌دیدگی یا ضایعات', 'direction' => 'out', 'requires_approval' => true],
            ['code' => 'adjustment_increase', 'name' => 'اصلاح موجودی (افزایش)', 'direction' => 'in',  'requires_approval' => true],
            ['code' => 'adjustment_decrease', 'name' => 'اصلاح موجودی (کاهش)',   'direction' => 'out', 'requires_approval' => true],
            ['code' => 'transfer_out',        'name' => 'انتقال به انبار دیگر', 'direction' => 'out', 'requires_approval' => true],
        ];

        // اجرای مجدد فقط عنوان و جهت را به‌روز می‌کند و انتخاب مدیر را حفظ می‌کند.
        TransactionType::upsert($types, ['code'], ['name', 'direction']);
    }
}