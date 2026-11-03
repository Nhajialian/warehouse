<?php

namespace App\Support;

use Carbon\CarbonInterface;

/**
 * ابزارهای نمایش فارسی: ارقام فارسی، جداکننده هزارگان و تاریخ شمسی.
 * تاریخ شمسی با الگوریتم استاندارد تبدیل میلادی به جلالی حساب می‌شود و پکیج اضافه لازم ندارد.
 */
class Fa
{
    private const DIGITS = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
    private const MONTHS = ['فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور', 'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند'];
    private const WEEKDAYS = ['یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه', 'شنبه'];

    // تبدیل ارقام لاتین به فارسی: 120 → ۱۲۰
    public static function digits(string|int|float|null $value): string
    {
        return str_replace(range(0, 9), self::DIGITS, (string) $value);
    }

    // عدد با جداکننده هزارگان و ارقام فارسی: 150000 → ۱۵۰٬۰۰۰
    public static function number(int|float|null $value): string
    {
        return self::digits(str_replace(',', '٬', number_format((float) $value)));
    }

    // تبدیل تاریخ میلادی به [سال، ماه، روز] شمسی
    public static function toJalali(int $gy, int $gm, int $gd): array
    {
        $gDaysInMonth = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
        $gy2 = $gm > 2 ? $gy + 1 : $gy;
        $days = 355666 + 365 * $gy + intdiv($gy2 + 3, 4) - intdiv($gy2 + 99, 100) + intdiv($gy2 + 399, 400) + $gd + $gDaysInMonth[$gm - 1];
        $jy = -1595 + 33 * intdiv($days, 12053);
        $days %= 12053;
        $jy += 4 * intdiv($days, 1461);
        $days %= 1461;
        if ($days > 365) {
            $jy += intdiv($days - 1, 365);
            $days = ($days - 1) % 365;
        }
        if ($days < 186) {
            return [$jy, 1 + intdiv($days, 31), 1 + $days % 31];
        }

        return [$jy, 7 + intdiv($days - 186, 30), 1 + ($days - 186) % 30];
    }

    // تاریخ کوتاه: ۱۴۰۵/۰۸/۱۲ — با $withTime ساعت هم اضافه می‌شود
    public static function date(?CarbonInterface $date, bool $withTime = false): string
    {
        if (! $date) {
            return '—';
        }
        $date = $date->copy()->setTimezone(config('app.timezone'));
        [$y, $m, $d] = self::toJalali($date->year, $date->month, $date->day);
        $text = sprintf('%04d/%02d/%02d', $y, $m, $d) . ($withTime ? ' ' . $date->format('H:i') : '');

        return self::digits($text);
    }

    // تاریخ کامل: سه‌شنبه ۱۲ آبان ۱۴۰۵
    public static function longDate(CarbonInterface $date): string
    {
        $date = $date->copy()->setTimezone(config('app.timezone'));
        [$y, $m, $d] = self::toJalali($date->year, $date->month, $date->day);

        return self::digits(self::WEEKDAYS[$date->dayOfWeek] . " {$d} " . self::MONTHS[$m - 1] . " {$y}");
    }

    // زمان خوانا: «امروز ۱۰:۴۲»، «دیروز ۱۶:۳۰» یا تاریخ کامل
    public static function when(?CarbonInterface $date): string
    {
        if (! $date) {
            return '—';
        }
        $local = $date->copy()->setTimezone(config('app.timezone'));
        if ($local->isToday()) {
            return self::digits('امروز ' . $local->format('H:i'));
        }
        if ($local->isYesterday()) {
            return self::digits('دیروز ' . $local->format('H:i'));
        }

        return self::date($local, true);
    }
}