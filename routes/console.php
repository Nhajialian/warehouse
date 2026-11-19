<?php

use App\Models\ApiClient;
use App\Services\BaleBot;
use App\Services\BaleService;
use App\Services\ReservationService;
use App\Services\SyncService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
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
/*
|--------------------------------------------------------------------------
| بات بله مدیر انبار (نوآوری پروژه)
|--------------------------------------------------------------------------
*/

// دستور: php artisan bale:send
// پیام‌های در صف بله (هشدارها) را می‌فرستد؛ ناموفق‌ها بعداً دوباره امتحان می‌شوند
Artisan::command('bale:send', function (BaleService $bale) {
    if (! $bale->enabled()) {
        $this->warn('BALE_BOT_TOKEN در .env تنظیم نشده؛ پیامی فرستاده نشد.');

        return;
    }

    $count = $bale->sendPending();
    $this->info("{$count} پیام بله ارسال شد.");
})->purpose('Send queued Bale bot messages');

Schedule::command('bale:send')->everyMinute()->withoutOverlapping();

// دستور: php artisan bale:webhook        ← آدرس وب‌هوک را به بله معرفی می‌کند (روی هاست، یک بار)
// دستور: php artisan bale:webhook --delete ← وب‌هوک را حذف می‌کند (برای استفاده از bale:poll روی لپ‌تاپ)
Artisan::command('bale:webhook {--delete}', function (BaleService $bale) {
    if (! $bale->enabled()) {
        $this->error('اول BALE_BOT_TOKEN را در .env بنویسید.');

        return 1;
    }

    try {
        if ($this->option('delete')) {
            $bale->call('deleteWebhook');
            $this->info('وب‌هوک بله حذف شد.');

            return 0;
        }

        $secret = (string) config('services.bale.webhook_secret');
        if (strlen($secret) < 20) {
            $this->error('BALE_WEBHOOK_SECRET در .env باید یک رشته تصادفی حداقل ۲۰ حرفی باشد.');

            return 1;
        }

        $url = route('bale.webhook', ['secret' => $secret]);
        if (! str_starts_with($url, 'https://')) {
            $this->error("آدرس باید https باشد (APP_URL را بررسی کنید): {$url}");

            return 1;
        }

        $bale->call('setWebhook', ['url' => $url]);
        $this->info('وب‌هوک بله تنظیم شد ✅ (آدرس به خاطر امنیت نمایش داده نمی‌شود)');
    } catch (Throwable $e) {
        $this->error('خطا: '.$e->getMessage());

        return 1;
    }
})->purpose('Register (or delete) the Bale bot webhook');

// دستور: php artisan bale:poll
// فقط برای لپ‌تاپ (جایی که بله به آن دسترسی ندارد): پیام‌های بات را خودش می‌گیرد. توقف: Ctrl+C
Artisan::command('bale:poll {--once}', function (BaleService $bale, BaleBot $bot) {
    if (! $bale->enabled()) {
        $this->error('اول BALE_BOT_TOKEN را در .env بنویسید.');

        return 1;
    }

    $this->info('در حال گرفتن پیام‌های بات... (توقف: Ctrl+C)');

    do {
        try {
            $updates = $bale->call('getUpdates', ['offset' => Cache::get('bale:offset', 0), 'timeout' => 20], 30);
        } catch (Throwable $e) {
            $this->error($e->getMessage());
            sleep(3);

            continue;
        }

        foreach ($updates ?? [] as $update) {
            Cache::forever('bale:offset', $update['update_id'] + 1);
            $this->line('پیام #'.$update['update_id']);
            $bot->handle($update);
        }

        // هشدارهای در صف هم همین‌جا فرستاده شوند (روی لپ‌تاپ cron نداریم)
        $bale->sendPending();

        if (empty($updates)) {
            sleep(1);
        }
    } while (! $this->option('once'));
})->purpose('Poll Bale bot updates (local development only)');
