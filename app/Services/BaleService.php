<?php

namespace App\Services;

use App\Models\BaleMessage;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * ارتباط با API بات بله (https://tapi.bale.ai/bot<TOKEN>/<method>).
 *
 * پیام‌ها اول در جدول bale_messages ثبت می‌شوند (الگوی Outbox):
 *  - پیام هشدار داخل همان تراکنش تغییر موجودی ثبت می‌شود؛ اگر تراکنش برگردد، پیام هم ثبت نمی‌شود.
 *  - دستور bale:send (هر دقیقه با cron) پیام‌های در صف را می‌فرستد و ناموفق‌ها را بعداً دوباره امتحان می‌کند.
 *  - جواب دستورهای بات (مثل «کم‌موجودها») همان لحظه فرستاده می‌شود و فقط اگر نرسید، در صف می‌ماند.
 */
class BaleService
{
    private const RETRY_DELAYS = [1, 5, 15, 60];   // دقیقه
    public const MAX_ATTEMPTS = 5;

    // بات فقط وقتی کار می‌کند که توکن در .env تنظیم شده باشد
    public function enabled(): bool
    {
        return filled(config('services.bale.token'));
    }

    // مدیران انبار فعالی که حساب بله‌شان را وصل کرده‌اند
    public function managers()
    {
        return User::where('is_active', true)
            ->whereNotNull('bale_chat_id')
            ->whereHas('role', fn ($q) => $q->where('name', 'warehouse_manager'))
            ->get();
    }

    /**
     * ثبت پیام برای همه مدیران وصل‌شده. برمی‌گرداند: تعداد پیام‌های ثبت‌شده.
     */
    public function notifyManagers(string $text, ?array $buttons = null): int
    {
        if (! $this->enabled()) {
            return 0;
        }

        $count = 0;
        foreach ($this->managers() as $manager) {
            $this->queue($manager->bale_chat_id, $text, $buttons);
            $count++;
        }

        return $count;
    }

    /**
     * $buttons: ردیف‌های دکمه شیشه‌ای، مثل [[['text' => 'کم‌موجودها', 'callback_data' => 'menu:low']]]
     */
    public function queue(string $chatId, string $text, ?array $buttons = null): BaleMessage
    {
        return BaleMessage::create([
            'chat_id' => $chatId,
            'text' => mb_substr($text, 0, 4000),
            'reply_markup' => $buttons ? ['inline_keyboard' => $buttons] : null,
            'status' => 'pending',
        ]);
    }

    // پاسخ فوری به کاربر بات؛ اگر نرسید در صف می‌ماند تا bale:send دوباره بفرستد
    public function reply(string $chatId, string $text, ?array $buttons = null): void
    {
        if ($this->enabled()) {
            $this->deliver($this->queue($chatId, $text, $buttons));
        }
    }

    /**
     * ارسال پیام‌های در صف. برمی‌گرداند: تعداد پیام‌های ارسال‌شده.
     */
    public function sendPending(int $limit = 100): int
    {
        if (! $this->enabled()) {
            return 0;
        }

        $sent = 0;
        $blockedChats = [];   // اگر پیامی به گفتگویی نرسید، بقیه پیام‌های همان گفتگو هم صبر کنند (ترتیب حفظ شود)

        $now = now();
        $messages = BaleMessage::where('status', 'pending')
            ->where(fn ($q) => $q->whereNull('next_retry_at')->orWhere('next_retry_at', '<=', $now))
            // پیش از محدود کردن تعداد، پیام‌های پشت یک تلاش معوق را فقط در همان گفت‌وگو کنار بگذار.
            ->whereNotExists(fn ($q) => $q->selectRaw('1')
                ->from('bale_messages as earlier')
                ->whereColumn('earlier.chat_id', 'bale_messages.chat_id')
                ->whereColumn('earlier.id', '<', 'bale_messages.id')
                ->where('earlier.status', 'pending')
                ->where('earlier.next_retry_at', '>', $now))
            ->orderBy('id')
            ->limit($limit)
            ->get();

        foreach ($messages as $message) {
            if (in_array($message->chat_id, $blockedChats, true)) {
                continue;
            }

            if ($this->deliver($message)) {
                $sent++;
            } else {
                $blockedChats[] = $message->chat_id;
            }
        }

        return $sent;
    }

    public function deliver(BaleMessage $message): bool
    {
        try {
            $this->call('sendMessage', array_filter([
                'chat_id' => $message->chat_id,
                'text' => $message->text,
                'reply_markup' => $message->reply_markup,
            ]));

            $message->update([
                'status' => 'sent',
                'sent_at' => now(),
                'attempts' => $message->attempts + 1,
                'last_error' => null,
            ]);

            return true;
        } catch (Throwable $e) {
            $attempts = $message->attempts + 1;
            $failed = $attempts >= self::MAX_ATTEMPTS;

            $message->update([
                'attempts' => $attempts,
                'last_error' => mb_substr($e->getMessage(), 0, 250),
                'status' => $failed ? 'failed' : 'pending',
                'next_retry_at' => $failed ? null : now()->addMinutes(self::RETRY_DELAYS[$attempts - 1]),
            ]);

            return false;
        }
    }

    // جواب دکمه شیشه‌ای (تا علامت «در حال بارگذاری» روی دکمه تمام شود). خطایش مهم نیست.
    public function answerCallback(string $callbackId, ?string $text = null): void
    {
        try {
            $this->call('answerCallbackQuery', array_filter(['callback_query_id' => $callbackId, 'text' => $text]));
        } catch (Throwable) {
            // بی‌اهمیت
        }
    }

    /**
     * فراخوانی یک متد API بله. در صورت خطا RuntimeException می‌دهد.
     * توکن در پیام خطا نمی‌آید.
     */
    public function call(string $method, array $params = [], int $timeout = 10): mixed
    {
        $url = rtrim(config('services.bale.api_url'), '/').'/bot'.config('services.bale.token').'/'.$method;

        try {
            $response = Http::acceptJson()->timeout($timeout)->asJson()->post($url, $params);
        } catch (Throwable $e) {
            throw new RuntimeException('connection_error: '.str_replace((string) config('services.bale.token'), '***', mb_substr($e->getMessage(), 0, 200)));
        }

        if (! $response->successful() || $response->json('ok') !== true) {
            throw new RuntimeException('HTTP '.$response->status().': '.mb_substr((string) $response->json('description', ''), 0, 150));
        }

        return $response->json('result');
    }
}
