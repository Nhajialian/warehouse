<?php

namespace Database\Seeders;

use App\Models\Unit;
use Illuminate\Database\Seeder;

class UnitSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['عدد', 'بطری', 'بسته', 'کارتن', 'لیتر', 'کیلوگرم'] as $name) {
            Unit::updateOrCreate(['name' => $name], ['is_active' => true]);
        }
    }
}