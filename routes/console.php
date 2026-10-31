<?php

use App\Services\ReservationService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// دستور: php artisan reservations:expire
// رزروهای فعالی که زمانشان گذشته را منقضی و موجودی‌شان را آزاد می‌کند
Artisan::command('reservations:expire', function (ReservationService $reservations) {
    $count = $reservations->expireOverdue();
    $this->info("{$count} رزرو منقضی شد.");
})->purpose('Expire overdue stock reservations');

// زمان‌بندی: هر دقیقه یک بار اجرا شود
Schedule::command('reservations:expire')->everyMinute();