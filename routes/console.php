<?php

use App\Models\ApiClient;
use App\Services\ReservationService;
use App\Services\SyncService;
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

// دستور: php artisan sync:send
// رویدادهای همگام‌سازی (تغییر کالا و موجودی) را برای فروشگاه ارسال می‌کند
Artisan::command('sync:send', function (SyncService $sync) {
    $count = $sync->sendPending();
    $this->info("{$count} رویداد ارسال شد.");
})->purpose('Send pending sync events to store webhooks');

// هر دقیقه؛ withoutOverlapping یعنی اگر اجرای قبلی هنوز تمام نشده، اجرای جدید شروع نشود
Schedule::command('sync:send')->everyMinute()->withoutOverlapping();

// دستور: php artisan store:webhook online-store http://... TOKEN
// آدرس و توکن وب‌هوک یک فروشگاه را تنظیم می‌کند (بدون نیاز به ویرایش مستقیم دیتابیس)
Artisan::command('store:webhook {client} {url} {token}', function (string $client, string $url, string $token) {
    $apiClient = ApiClient::where('name', $client)->first();

    if (! $apiClient) {
        $this->error("فروشگاهی با نام «{$client}» پیدا نشد.");

        return 1;
    }

    if (! filter_var($url, FILTER_VALIDATE_URL)) {
        $this->error('آدرس وب‌هوک معتبر نیست.');

        return 1;
    }

    $apiClient->update(['webhook_url' => $url, 'webhook_token' => $token]);
    $this->info("وب‌هوک «{$client}» تنظیم شد: {$url}");
})->purpose('Set the webhook URL and token of an API client');