<?php

namespace App\Services;

use App\Exceptions\StockOperationException;
use App\Models\ApiClient;
use App\Models\InventoryTransaction;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\StockReservation;
use App\Models\TransactionType;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * رزرو موجودی برای سفارش‌های فروشگاه.
 *
 *   reserve  ← سفارش ثبت شد: موجودی رزروشده زیاد می‌شود (فیزیکی دست نمی‌خورد)
 *   finalize ← پرداخت موفق: فیزیکی و رزروشده هر دو کم می‌شوند + سند خروج «فروش اینترنتی»
 *   release  ← سفارش لغو شد: رزروشده کم می‌شود و کالا دوباره قابل فروش است
 *   expireOverdue ← رزروهایی که تا زمان انقضا نهایی نشدند، خودکار آزاد می‌شوند
 *
 * همه عملیات: داخل تراکنش + قفل ردیف + ثبت در stock_movements.
 */
class ReservationService
{
    public const DEFAULT_TTL_MINUTES = 30;

    /**
     * $items نمونه: [['sku' => 'DRK-001', 'quantity' => 3], ...]
     * اگر همین کلید (idempotencyKey) قبلاً استفاده شده باشد، رزرو قبلی برگردانده می‌شود.
     * برای تشخیص رزرو جدید از قبلی: $reservation->wasRecentlyCreated
     */
    public function reserve(
        ApiClient $client,
        string $orderId,
        array $items,
        string $idempotencyKey,
        int $ttlMinutes = self::DEFAULT_TTL_MINUTES
    ): StockReservation {
        $items = $this->normalizeItems($items);

        // درخواست تکراری؟ پاسخ قبلی را بدون اجرای دوباره برگردان
        if ($existing = $this->findByKey($client, $idempotencyKey)) {
            return $this->replay($existing, $orderId, $items);
        }

        // شناسه کالاها را بیرون از تراکنش می‌گیریم تا قفل‌گذاری، مثل بقیه عملیات، روی کلید اصلی باشد
        $productIds = Product::whereIn('sku', array_keys($items))->pluck('id');

        try {
            return DB::transaction(function () use ($client, $orderId, $items, $idempotencyKey, $ttlMinutes, $productIds) {
                // شماره سفارش در محدوده هر فروشگاه یکتاست. حتی دو سبد با کالاهای متفاوت
                // باید پیش از بررسی کلید و سفارش روی یک ردیف مشترک همگام شوند.
                ApiClient::whereKey($client->id)->lockForUpdate()->firstOrFail();

                // قفل کالاها به ترتیب id (جلوگیری از قفل متقابل)
                $products = Product::whereIn('id', $productIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('sku');

                // بررسی دوباره کلید بعد از گرفتن قفل: اگر درخواست هم‌زمان با همین کلید زودتر تمام شده باشد،
                // همان رزرو برگردانده می‌شود (وگرنه ممکن بود به اشتباه «موجودی کافی نیست» بدهیم)
                if ($existing = $this->findByKey($client, $idempotencyKey)) {
                    return $this->replay($existing, $orderId, $items);
                }

                // کلید تکراری بالاتر پاسخ داده شد. با کلید تازه فقط پس از آزادسازی یا انقضا
                // اجازه ثبت مجدد همان سفارش را می‌دهیم.
                if (StockReservation::where('api_client_id', $client->id)
                    ->where('external_order_id', $orderId)
                    ->whereIn('status', ['active', 'finalized'])
                    ->exists()) {
                    throw new StockOperationException('duplicate_order', 'این سفارش قبلاً رزرو یا نهایی شده است.');
                }

                // همه کالاها باید وجود داشته باشند و فعال باشند (دسته‌شان هم فعال باشد)
                foreach (array_keys($items) as $sku) {
                    $product = $products->get($sku);
                    if (! $product || ! $product->is_active || ! $product->category->is_active) {
                        throw new StockOperationException('product_not_found', "کالای {$sku} پیدا نشد یا غیرفعال است.");
                    }
                }

                // همه یا هیچ: اگر حتی یک کالا کم باشد، هیچ چیز رزرو نمی‌شود
                $shortages = [];
                foreach ($items as $sku => $quantity) {
                    $available = $products->get($sku)->available_stock;
                    if ($quantity > $available) {
                        $shortages[] = ['sku' => $sku, 'requested' => $quantity, 'available_stock' => $available];
                    }
                }
                if ($shortages !== []) {
                    throw new StockOperationException(
                        'insufficient_stock',
                        'موجودی قابل فروش برای برخی کالاها کافی نیست.',
                        $shortages
                    );
                }

                $reservation = StockReservation::create([
                    'api_client_id' => $client->id,
                    'external_order_id' => $orderId,
                    'idempotency_key' => $idempotencyKey,
                    'status' => 'active',
                    'expires_at' => now()->addMinutes($ttlMinutes),
                ]);

                foreach ($items as $sku => $quantity) {
                    $product = $products->get($sku);

                    $reservation->items()->create(['product_id' => $product->id, 'quantity' => $quantity]);

                    $product->reserved_stock += $quantity;
                    $product->save();

                    $this->recordMovement($product, 'reserve', 0, $quantity, $reservation);
                }

                return $reservation->load('items.product');
            }, 3);   // اگر دیتابیس بن‌بست (deadlock) تشخیص دهد، تراکنش تا ۳ بار اجرا می‌شود
        } catch (StockOperationException $e) {
            // نوآوری: رزرو به خاطر کمبود رد شد → هشدار «تقاضای ازدست‌رفته» برای مدیر انبار
            // (بیرون از تراکنش، چون تراکنش رزرو برگشته است)
            if ($e->errorCode === 'insufficient_stock') {
                app(StockAlertService::class)->lostDemand($e->details);
            }
            throw $e;
        } catch (UniqueConstraintViolationException $e) {
            // دو درخواست هم‌زمان با یک کلید: دومی به قید unique دیتابیس خورد → نتیجه اولی را برگردان
            $existing = $this->findByKey($client, $idempotencyKey);
            if ($existing) {
                return $this->replay($existing, $orderId, $items);
            }
            throw $e;
        }
    }

    /**
     * نهایی‌سازی پس از پرداخت موفق. تکرار آن اثری ندارد.
     */
    public function finalize(StockReservation $reservation): StockReservation
    {
        return DB::transaction(function () use ($reservation) {
            $reservation = StockReservation::with('items')->lockForUpdate()->findOrFail($reservation->id);

            if ($reservation->status === 'finalized') {
                return $reservation->load('items.product');   // قبلاً نهایی شده؛ دوباره کم نمی‌کنیم
            }

            $this->ensureActive($reservation, 'فقط رزرو فعال قابل نهایی‌سازی است.');

            $systemUser = User::where('email', 'system@warehouse.internal')->firstOrFail();
            $type = TransactionType::where('code', 'online_sale')->firstOrFail();

            // سند خروج «فروش اینترنتی» که مستقیم تأییدشده ثبت می‌شود
            $document = InventoryTransaction::create([
                'document_number' => (string) Str::uuid(),
                'document_date' => now()->toDateString(),
                'transaction_type_id' => $type->id,
                'status' => 'approved',
                'source' => 'api',
                'reservation_id' => $reservation->id,
                'created_by' => $systemUser->id,
                'approval_mode' => InventoryTransaction::APPROVAL_AUTOMATIC,
                'approved_by' => $systemUser->id,
                'approved_at' => now(),
                'notes' => "سفارش فروشگاه: {$reservation->external_order_id}",
            ]);
            $document->update(['document_number' => sprintf('WH-%06d', $document->id)]);

            $products = $this->lockProducts($reservation);

            foreach ($reservation->items as $item) {
                $product = $products->get($item->product_id);

                $document->items()->create([
                    'product_id' => $product->id,
                    'quantity' => $item->quantity,
                    'unit_price' => $product->final_price,   // قیمت فروش واقعی (بعد از تخفیف),
                ]);

                // کالا واقعاً از انبار خارج می‌شود: هم فیزیکی و هم رزروشده کم می‌شوند
                $product->physical_stock -= $item->quantity;
                $product->reserved_stock -= $item->quantity;
                $product->save();

                $this->recordMovement($product, 'finalize', -$item->quantity, -$item->quantity, $reservation, $document);
            }

            $reservation->update(['status' => 'finalized', 'finalized_at' => now()]);

            return $reservation->load('items.product');
        }, 3);
    }

    /**
     * آزادسازی در صورت لغو سفارش یا ناموفق بودن پرداخت. تکرار آن اثری ندارد.
     */
    public function release(StockReservation $reservation): StockReservation
    {
        return DB::transaction(function () use ($reservation) {
            $reservation = StockReservation::with('items')->lockForUpdate()->findOrFail($reservation->id);

            // قبلاً آزاد یا منقضی شده: موجودی‌اش برگشته، کاری لازم نیست
            if (in_array($reservation->status, ['released', 'expired'], true)) {
                return $reservation->load('items.product');
            }

            if ($reservation->status !== 'active') {
                throw new StockOperationException('invalid_status', 'رزرو نهایی‌شده قابل آزادسازی نیست.');
            }

            $this->freeReservedStock($reservation);
            $reservation->update(['status' => 'released', 'released_at' => now()]);

            return $reservation->load('items.product');
        }, 3);
    }

    /**
     * رزروهای فعالی که زمانشان گذشته را منقضی و موجودی‌شان را آزاد می‌کند.
     * خروجی: تعداد رزروهای منقضی‌شده.
     */
    public function expireOverdue(): int
    {
        $ids = StockReservation::where('status', 'active')
            ->where('expires_at', '<=', now())
            ->pluck('id');

        $count = 0;

        foreach ($ids as $id) {
            // هر رزرو در تراکنش جدا؛ خطای یکی بقیه را متوقف نمی‌کند
            $count += DB::transaction(function () use ($id) {
                $reservation = StockReservation::with('items')->lockForUpdate()->find($id);

                // ممکن است همین حالا نهایی یا آزاد شده باشد
                if (! $reservation || $reservation->status !== 'active' || $reservation->expires_at->isFuture()) {
                    return 0;
                }

                $this->freeReservedStock($reservation);
                $reservation->update(['status' => 'expired', 'released_at' => now()]);

                return 1;
            }, 3);
        }

        return $count;
    }

    // ------------------------------------------------------------------ کمکی‌ها

    private function freeReservedStock(StockReservation $reservation): void
    {
        $products = $this->lockProducts($reservation);

        foreach ($reservation->items as $item) {
            $product = $products->get($item->product_id);
            $product->reserved_stock -= $item->quantity;
            $product->save();

            $this->recordMovement($product, 'release', 0, -$item->quantity, $reservation);
        }
    }

    private function ensureActive(StockReservation $reservation, string $message): void
    {
        if ($reservation->status !== 'active') {
            throw new StockOperationException('invalid_status', $message);
        }

        if ($reservation->expires_at->isPast()) {
            throw new StockOperationException('invalid_status', 'زمان این رزرو تمام شده است.');
        }
    }

    private function lockProducts(StockReservation $reservation)
    {
        return Product::whereIn('id', $reservation->items->pluck('product_id'))
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');
    }

    private function recordMovement(
        Product $product,
        string $type,
        int $onHandChange,
        int $reservedChange,
        StockReservation $reservation,
        ?InventoryTransaction $document = null
    ): void {
        StockMovement::create([
            'product_id' => $product->id,
            'movement_type' => $type,
            'on_hand_change' => $onHandChange,
            'reserved_change' => $reservedChange,
            'on_hand_after' => $product->physical_stock,
            'reserved_after' => $product->reserved_stock,
            'inventory_transaction_id' => $document?->id,
            'stock_reservation_id' => $reservation->id,
            'api_client_id' => $reservation->api_client_id,
        ]);
    }

    private function findByKey(ApiClient $client, string $key): ?StockReservation
    {
        return StockReservation::with('items.product')
            ->where('api_client_id', $client->id)
            ->where('idempotency_key', $key)
            ->first();
    }

    /**
     * همان کلید با همان محتوا → رزرو قبلی. همان کلید با محتوای متفاوت → خطا.
     */
    private function replay(StockReservation $existing, string $orderId, array $items): StockReservation
    {
        $previous = $existing->items->mapWithKeys(fn ($i) => [$i->product->sku => $i->quantity])->all();
        ksort($previous);

        if ($existing->external_order_id !== $orderId || $previous !== $items) {
            throw new StockOperationException(
                'idempotency_conflict',
                'این کلید قبلاً برای درخواست دیگری استفاده شده است.'
            );
        }

        return $existing;
    }

    /**
     * بررسی اقلام و تبدیل به شکل ['SKU' => تعداد] مرتب‌شده.
     */
    private function normalizeItems(array $items): array
    {
        if ($items === []) {
            throw new StockOperationException('empty_items', 'سفارش باید حداقل یک قلم کالا داشته باشد.');
        }

        $result = [];
        foreach ($items as $item) {
            $sku = $item['sku'] ?? null;
            $quantity = $item['quantity'] ?? null;

            if (! is_string($sku) || $sku === '') {
                throw new StockOperationException('invalid_item', 'کد کالا (sku) الزامی است.');
            }
            if (! is_int($quantity) || $quantity <= 0) {
                throw new StockOperationException('invalid_quantity', 'تعداد هر قلم باید عدد صحیح مثبت باشد.');
            }
            if (isset($result[$sku])) {
                throw new StockOperationException('duplicate_product', 'هر کالا فقط یک‌بار در سفارش می‌آید.');
            }

            $result[$sku] = $quantity;
        }

        ksort($result);

        return $result;
    }
}
