<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const COLUMNS = [
        'stock_reservations' => 'expires_at',
        'stock_alerts' => 'last_seen_at',
    ];

    public function up(): void
    {
        $this->adjustTimestamps(removeAutoUpdate: true);
    }

    public function down(): void
    {
        // بازگشت به تعریف اولیهٔ timestamp بدون تعیین صریح مقدار پیش‌فرض.
        $this->adjustTimestamps(removeAutoUpdate: false);
    }

    private function adjustTimestamps(bool $removeAutoUpdate): void
    {
        $db = DB::connection();
        if (! in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        foreach (self::COLUMNS as $table => $column) {
            // در برخی تنظیمات سرور، اولین TIMESTAMP به‌صورت ضمنی ON UPDATE می‌گیرد.
            $definition = $db->selectOne(
                'SELECT EXTRA AS flags, COLUMN_DEFAULT AS initial_value
                 FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                [$db->getTablePrefix().$table, $column]
            );

            $autoUpdate = str_contains(strtolower($definition->flags ?? ''), 'on update current_timestamp');
            $default = strtolower($definition->initial_value ?? '');

            if ($removeAutoUpdate !== $autoUpdate || ! in_array($default, ['current_timestamp()', 'current_timestamp'], true)) {
                continue;
            }

            Schema::table($table, function (Blueprint $blueprint) use ($column, $removeAutoUpdate) {
                $timestamp = $blueprint->timestamp($column);
                if ($removeAutoUpdate) {
                    // مقدار پیش‌فرض فقط برای درج است. تغییر وضعیت نباید زمان را عوض کند.
                    $timestamp->useCurrent();
                }
                $timestamp->change();
            });
        }
    }
};
