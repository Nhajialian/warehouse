<?php

namespace App\Services;

use App\Exceptions\StockOperationException;
use App\Models\Product;
use App\Models\StockAlert;
use App\Models\User;
use App\Support\Fa;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * پردازش پیام‌ها و دکمه‌های بات بله مدیر انبار.
 *
 * امنیت:
 *  - فقط گفتگویی که با «کد یک‌بارمصرف» از پنل وصل شده (bale_chat_id) به اطلاعات انبار دسترسی دارد.
 *  - فقط مدیر انبار فعال؛ اگر کاربر غیرفعال شود یا نقشش عوض شود، اتصالش همان لحظه قطع می‌شود.
 *  - حدس زدن کد اتصال: حداکثر ۵ تلاش در ۱۰ دقیقه برای هر گفتگو.
 *  - ثبت ورود کالا دو مرحله دارد (تأیید با دکمه) و هر تأیید فقط یک بار اجرا می‌شود.
 */
class BaleBot
{
    public const MAX_QUANTITY = 100000;
    private const STATE_MINUTES = 10;

    public function __construct(
        private BaleService $bale,
        private ReportService $reports,
        private StockService $stock,
    ) {
    }

    /**
     * یک update از بله (از وب‌هوک یا getUpdates).
     */
    public function handle(array $update): void
    {
        if (isset($update['callback_query'])) {
            $this->handleCallback($update['callback_query']);
        } elseif (isset($update['message']['chat']['id'])) {
            $this->handleMessage($update['message']);
        }
    }

    // ---------------- پیام متنی ----------------

    private function handleMessage(array $message): void
    {
        // فقط گفتگوی خصوصی (نه گروه و کانال)
        if (($message['chat']['type'] ?? 'private') !== 'private') {
            return;
        }

        $chatId = (string) $message['chat']['id'];
        $text = $this->normalize($message['text'] ?? '');
        $user = $this->linkedUser($chatId);

        if (! $user) {
            $this->handleGuest($chatId, $text);

            return;
        }

        // منتظر تعداد ورود کالا هستیم؟ (بعد از زدن دکمه «ثبت ورود این کالا»)
        if (preg_match('/^\d+$/', $text) && ($productId = Cache::get($this->awaitKey($chatId)))) {
            $this->askConfirm($user, $chatId, Product::find($productId), (int) $text);

            return;
        }

        // ثبت ورود با یک پیام: «ورود BDW-001 50» یا «/in BDW-001 50»
        if (preg_match('/^(?:\/in|ورود)\s+(\S+)\s+(\d+)$/u', $text, $m)) {
            $this->askConfirm($user, $chatId, Product::where('sku', mb_strtoupper($m[1]))->first(), (int) $m[2]);

            return;
        }

        match (true) {
            in_array($text, ['/low', 'کم موجود', 'کم‌موجود', 'کم‌موجودها'], true) => $this->sendLow($chatId),
            in_array($text, ['/alerts', 'هشدار', 'هشدارها'], true) => $this->sendAlerts($chatId),
            in_array($text, ['/forecast', 'پیش‌بینی', 'پیش بینی'], true) => $this->sendForecast($chatId),
            in_array($text, ['/in', 'ورود'], true) => $this->sendReceiptHelp($chatId),
            $text === '/unlink' => $this->unlink($user, $chatId),
            default => $this->sendMenu($chatId, "سلام {$user->name} 👋\nچه کاری انجام بدهم؟"),
        };
    }

    // گفتگوی وصل‌نشده: فقط کد اتصال قبول می‌شود
    private function handleGuest(string $chatId, string $text): void
    {
        if (! preg_match('/^(?:\/start\s+|\/link\s+)?(\d{6})$/', $text, $m)) {
            $this->bale->reply($chatId, implode("\n", [
                'سلام 👋 این بات سامانه مدیریت انبار است و فقط برای مدیر انبار کار می‌کند.',
                'برای اتصال: وارد پنل انبار شوید ← «هشدارها و بات بله» ← «ساخت کد اتصال» و کد ۶ رقمی را همین‌جا بفرستید.',
            ]));

            return;
        }

        $limiterKey = 'bale-link:'.$chatId;
        if (RateLimiter::tooManyAttempts($limiterKey, 5)) {
            $this->bale->reply($chatId, '⛔ تلاش‌های زیادی انجام شد. ۱۰ دقیقه دیگر دوباره امتحان کنید.');

            return;
        }
        RateLimiter::hit($limiterKey, 600);

        $user = User::where('bale_link_code', hash('sha256', $m[1]))
            ->where('bale_link_expires_at', '>', now())
            ->where('is_active', true)
            ->whereHas('role', fn ($q) => $q->where('name', 'warehouse_manager'))
            ->first();

        if (! $user) {
            $this->bale->reply($chatId, '❌ کد اشتباه است یا زمانش (۱۰ دقیقه) گذشته. از پنل کد تازه بسازید.');

            return;
        }

        // هر گفتگو فقط به یک کاربر وصل است
        User::where('bale_chat_id', $chatId)->update(['bale_chat_id' => null]);
        $user->forceFill(['bale_chat_id' => $chatId, 'bale_link_code' => null, 'bale_link_expires_at' => null])->save();
        RateLimiter::clear($limiterKey);

        $this->sendMenu($chatId, "✅ حساب «{$user->name}» به این گفتگو وصل شد.\nاز این به بعد هشدارهای کمبود و تقاضای ازدست‌رفته همین‌جا می‌آید.");
    }

    // ---------------- دکمه‌های شیشه‌ای ----------------

    private function handleCallback(array $callback): void
    {
        $chatId = (string) ($callback['message']['chat']['id'] ?? $callback['from']['id'] ?? '');
        $data = (string) ($callback['data'] ?? '');
        $this->bale->answerCallback((string) ($callback['id'] ?? ''));

        $user = $chatId !== '' ? $this->linkedUser($chatId) : null;
        if (! $user) {
            if ($chatId !== '') {
                $this->bale->reply($chatId, 'این گفتگو به حساب مدیر انبار وصل نیست.');
            }

            return;
        }

        [$action, $arg] = array_pad(explode(':', $data, 2), 2, null);

        match ($action) {
            'menu' => match ($arg) {
                'low' => $this->sendLow($chatId),
                'alerts' => $this->sendAlerts($chatId),
                'forecast' => $this->sendForecast($chatId),
                default => $this->sendReceiptHelp($chatId),
            },
            'in' => $this->askQuantity($chatId, Product::find((int) $arg)),
            'q' => $this->askConfirm($user, $chatId, Product::find((int) Str::before((string) $arg, ':')), (int) Str::after((string) $arg, ':')),
            'ok' => $this->confirmReceipt($user, $chatId, (string) $arg),
            'no' => $this->cancelReceipt($chatId, (string) $arg),
            default => $this->sendMenu($chatId, 'چه کاری انجام بدهم؟'),
        };
    }

    // ---------------- ثبت ورود کالا ----------------

    private function askQuantity(string $chatId, ?Product $product): void
    {
        if (! $product || ! $product->is_active) {
            $this->bale->reply($chatId, 'کالا پیدا نشد یا غیرفعال است.');

            return;
        }

        Cache::put($this->awaitKey($chatId), $product->id, now()->addMinutes(self::STATE_MINUTES));
        $suggest = $this->reports->productForecast($product)->suggest;

        $buttons = $suggest > 0
            ? [[['text' => '✔️ '.Fa::number($suggest).' عدد (پیشنهادی)', 'callback_data' => "q:{$product->id}:{$suggest}"]]]
            : null;

        $this->bale->reply($chatId, "📥 ثبت ورود «{$product->name}» ({$product->sku})\nچند عدد وارد انبار شد؟ فقط عدد را بفرستید.", $buttons);
    }

    private function askConfirm(User $user, string $chatId, ?Product $product, int $quantity): void
    {
        Cache::forget($this->awaitKey($chatId));

        if (! $product) {
            $this->bale->reply($chatId, '❌ کالایی با این کد پیدا نشد. نمونه درست: ورود BDW-001 50');

            return;
        }
        if (! $product->is_active) {
            $this->bale->reply($chatId, "❌ کالای {$product->sku} غیرفعال است و ورود برایش ثبت نمی‌شود.");

            return;
        }
        if ($quantity < 1 || $quantity > self::MAX_QUANTITY) {
            $this->bale->reply($chatId, '❌ تعداد باید عددی بین ۱ و '.Fa::number(self::MAX_QUANTITY).' باشد.');

            return;
        }

        // تأیید با یک شناسه تصادفی یک‌بارمصرف؛ زدن دوباره دکمه، سند دوم نمی‌سازد
        $nonce = Str::random(12);
        Cache::put('bale:confirm:'.$nonce, [
            'user_id' => $user->id, 'chat_id' => $chatId, 'product_id' => $product->id, 'quantity' => $quantity,
        ], now()->addMinutes(self::STATE_MINUTES));

        $this->bale->reply($chatId, implode("\n", [
            '🧾 ثبت سند ورود کالا (رسید)',
            "کالا: {$product->name} ({$product->sku})",
            'تعداد: '.Fa::number($quantity).' '.($product->unit?->name ?? 'عدد'),
            'موجودی فعلی: '.Fa::number($product->physical_stock),
            'تأیید می‌کنید؟',
        ]), [[
            ['text' => '✅ تأیید و ثبت', 'callback_data' => 'ok:'.$nonce],
            ['text' => '❌ انصراف', 'callback_data' => 'no:'.$nonce],
        ]]);
    }

    private function confirmReceipt(User $user, string $chatId, string $nonce): void
    {
        // pull = خواندن و پاک کردن؛ تأیید دوم چیزی پیدا نمی‌کند
        $data = Cache::pull('bale:confirm:'.$nonce);

        // Cache::add اتمی است: اگر دو درخواست هم‌زمان برسند، فقط یکی از آن‌ها ادامه می‌دهد
        if (! $data || $data['chat_id'] !== $chatId || $data['user_id'] !== $user->id
            || ! Cache::add('bale:used:'.$nonce, true, now()->addMinutes(self::STATE_MINUTES))) {
            $this->bale->reply($chatId, 'این درخواست قبلاً انجام شده یا زمانش گذشته است.');

            return;
        }

        try {
            // سند مدیر انبار همان لحظه تأیید و روی موجودی اعمال می‌شود (مثل ثبت از پنل)
            $document = $this->stock->createDocument(
                'purchase_receipt',
                [['product_id' => $data['product_id'], 'quantity' => $data['quantity']]],
                $user,
                'ثبت از بات بله',
                approveNow: true,
            );
        } catch (StockOperationException $e) {
            $this->bale->reply($chatId, '❌ '.$e->getMessage());

            return;
        }

        $product = Product::find($data['product_id']);
        $this->bale->reply($chatId, implode("\n", [
            "✅ سند {$document->document_number} ثبت و تأیید شد.",
            "{$product->name}: موجودی فیزیکی ".Fa::number($product->physical_stock).'، قابل فروش '.Fa::number($product->available_stock),
        ]), $this->menuButtons());
    }

    private function cancelReceipt(string $chatId, string $nonce): void
    {
        Cache::forget('bale:confirm:'.$nonce);
        $this->bale->reply($chatId, 'لغو شد. سندی ثبت نشد.', $this->menuButtons());
    }

    private function sendReceiptHelp(string $chatId): void
    {
        $buttons = $this->reports->low(null)->take(6)
            ->map(fn (Product $p) => [['text' => "📥 {$p->name} ({$p->sku})", 'callback_data' => 'in:'.$p->id]])
            ->values()->all();

        $this->bale->reply($chatId, implode("\n", [
            '📥 ثبت ورود کالا',
            'یکی از کالاهای کم‌موجود زیر را بزنید، یا این‌طور بنویسید:',
            'ورود کدکالا تعداد',
            'مثال: ورود BDW-001 50',
        ]), $buttons ?: null);
    }

    // ---------------- گزارش‌ها ----------------

    private function sendLow(string $chatId): void
    {
        $low = $this->reports->low(null);

        if ($low->isEmpty()) {
            $this->bale->reply($chatId, '✅ هیچ کالایی کم‌موجود نیست.', $this->menuButtons());

            return;
        }

        $lines = ['📉 کالاهای کم‌موجود ('.Fa::number($low->count()).' کالا)', ''];
        foreach ($low->take(15) as $p) {
            $lines[] = ($p->available_stock <= 0 ? '⛔ ' : '🟠 ')."{$p->name} ({$p->sku})";
            $lines[] = '    قابل فروش '.Fa::number($p->available_stock).' از حداقل '.Fa::number($p->min_stock);
        }

        $buttons = $low->take(4)
            ->map(fn (Product $p) => [['text' => "📥 ورود {$p->sku}", 'callback_data' => 'in:'.$p->id]])
            ->values()->all();

        $this->bale->reply($chatId, implode("\n", $lines), $buttons);
    }

    private function sendAlerts(string $chatId): void
    {
        $alerts = StockAlert::open()->with('product')->latest('last_seen_at')->take(15)->get();

        if ($alerts->isEmpty()) {
            $this->bale->reply($chatId, '✅ هشدار بازی وجود ندارد.', $this->menuButtons());

            return;
        }

        $lines = ['🔔 هشدارهای باز', ''];
        foreach ($alerts as $a) {
            if ($a->type === StockAlert::LOST_DEMAND) {
                $lines[] = "🔴 {$a->product->name} ({$a->product->sku})";
                $lines[] = '    تقاضای ازدست‌رفته: '.Fa::number($a->hits).' سفارش رد شد، '.Fa::number($a->lost_quantity).' عدد کم بود';
            } else {
                $lines[] = "🟠 {$a->product->name} ({$a->product->sku})";
                $lines[] = '    کمبود موجودی از '.Fa::when($a->created_at).' — الان قابل فروش '.Fa::number($a->product->available_stock);
            }
        }

        $this->bale->reply($chatId, implode("\n", $lines), $this->menuButtons());
    }

    private function sendForecast(string $chatId): void
    {
        $rows = $this->reports->forecast(ReportService::periodStart(30), 30, null)
            ->filter(fn ($r) => $r->daysLeft <= ReportService::COVER_DAYS)
            ->take(10);

        if ($rows->isEmpty()) {
            $this->bale->reply($chatId, '✅ با روند فروش ۳۰ روز اخیر، هیچ کالایی در '.Fa::number(ReportService::COVER_DAYS).' روز آینده تمام نمی‌شود.', $this->menuButtons());

            return;
        }

        $lines = ['📈 پیش‌بینی اتمام موجودی (بر اساس فروش ۳۰ روز اخیر)', ''];
        foreach ($rows as $r) {
            $days = (int) floor($r->daysLeft);
            $lines[] = ($r->daysLeft <= ReportService::URGENT_DAYS ? '🔴 ' : '🟡 ')."{$r->product->name} ({$r->product->sku})";
            $lines[] = '    '.($days < 1 ? 'کمتر از یک روز' : 'حدود '.Fa::number($days).' روز').' — پیشنهاد سفارش '.Fa::number($r->suggest).' عدد';
        }

        $this->bale->reply($chatId, implode("\n", $lines), $this->menuButtons());
    }

    private function sendMenu(string $chatId, string $text): void
    {
        $this->bale->reply($chatId, $text, $this->menuButtons());
    }

    private function menuButtons(): array
    {
        return [
            [['text' => '📉 کم‌موجودها', 'callback_data' => 'menu:low'], ['text' => '🔔 هشدارهای باز', 'callback_data' => 'menu:alerts']],
            [['text' => '📈 پیش‌بینی اتمام', 'callback_data' => 'menu:forecast'], ['text' => '📥 ثبت ورود کالا', 'callback_data' => 'menu:in']],
        ];
    }

    private function unlink(User $user, string $chatId): void
    {
        $user->forceFill(['bale_chat_id' => null])->save();
        $this->bale->reply($chatId, 'اتصال این گفتگو قطع شد. دیگر هشداری اینجا نمی‌آید.');
    }

    // ---------------- کمکی ----------------

    // کاربر وصل‌شده به این گفتگو؛ اگر دیگر مدیر انبار فعال نیست، اتصالش قطع می‌شود
    private function linkedUser(string $chatId): ?User
    {
        $user = User::with('role')->where('bale_chat_id', $chatId)->first();

        if ($user && (! $user->is_active || $user->role->name !== 'warehouse_manager')) {
            $user->forceFill(['bale_chat_id' => null])->save();

            return null;
        }

        return $user;
    }

    private function awaitKey(string $chatId): string
    {
        return 'bale:await:'.$chatId;
    }

    // ارقام فارسی و عربی → لاتین، فاصله‌های اضافه حذف
    private function normalize(string $text): string
    {
        $text = strtr($text, [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);

        return trim(preg_replace('/\s+/u', ' ', $text));
    }
}
