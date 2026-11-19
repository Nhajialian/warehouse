<?php

namespace App\Services;

use App\Models\Product;
use App\Models\StockAlert;
use App\Support\Fa;
use Throwable;

/**
 * سامانه هوشمند تأمین موجودی (نوآوری پروژه).
 *
 * دو نوع هشدار برای مدیر انبار:
 *  ۱. کمبود موجودی (low_stock): موجودی قابل فروش به «حداقل موجودی» کالا رسید.
 *  ۲. تقاضای ازدست‌رفته (lost_demand): مشتری فروشگاه خواست بخرد ولی رزرو به خاطر کمبود رد شد (خطای ۴۰۹).
 *     این اطلاعات در هیچ گزارش دیگری دیده نمی‌شود، چون رزرو ردشده هیچ ردی در دیتابیس نمی‌گذارد.
 *
 * قانون‌ها:
 *  - برای هر کالا از هر نوع فقط یک هشدار باز؛ تکرارها فقط شمارنده را بالا می‌برند (پیام تکراری نمی‌رود).
 *  - هشدار با ورود کالا (افزایش موجودی فیزیکی) رفع می‌شود؛ هشدار کمبود فقط اگر قابل فروش از حداقل بالاتر برود.
 *  - خطای این بخش هیچ‌وقت عملیات اصلی انبار یا پاسخ API را خراب نمی‌کند.
 */
class StockAlertService
{
    public function __construct(
        private BaleService $bale,
        private ReportService $reports,
    ) {
    }

    /**
     * بعد از هر تغییر کالا صدا زده می‌شود (رویداد updated مدل Product، داخل همان تراکنش).
     */
    public function productChanged(Product $product): void
    {
        try {
            // ورود کالا → رفع هشدارها
            if ($product->wasChanged('physical_stock') && $product->physical_stock > $product->getOriginal('physical_stock')) {
                $this->resolve($product);
            }

            if ($product->wasChanged(['physical_stock', 'reserved_stock', 'min_stock', 'is_active'])) {
                $this->check($product);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * بررسی کمبود یک کالا. برای جاهایی که کالا بدون رویداد مدل ذخیره می‌شود
     * (مثل فرم ویرایش کالا که حداقل موجودی را عوض می‌کند) مستقیم صدا زده می‌شود.
     */
    public function check(Product $product): void
    {
        try {
            if ($product->is_active && $product->available_stock <= $product->min_stock) {
                $this->lowStock($product);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * رزرو فروشگاه به خاطر کمبود رد شد (بیرون از تراکنش رزرو، چون آن تراکنش برگشته).
     * $shortages همان جزئیات خطای ۴۰۹: [['sku' => ..., 'requested' => ..., 'available_stock' => ...], ...]
     */
    public function lostDemand(array $shortages): void
    {
        try {
            foreach ($shortages as $row) {
                $product = Product::where('sku', $row['sku'])->first();
                if (! $product) {
                    continue;
                }

                $missing = max($row['requested'] - max($row['available_stock'], 0), 0);
                $alert = StockAlert::open()->where('product_id', $product->id)->where('type', StockAlert::LOST_DEMAND)->first();

                if ($alert) {
                    // تکرار: فقط شمارنده‌ها (پیام تکراری نمی‌فرستیم)
                    $alert->update([
                        'hits' => $alert->hits + 1,
                        'lost_quantity' => $alert->lost_quantity + $missing,
                        'last_seen_at' => now(),
                    ]);

                    continue;
                }

                StockAlert::create([
                    'product_id' => $product->id,
                    'type' => StockAlert::LOST_DEMAND,
                    'lost_quantity' => $missing,
                    'available_at_alert' => $product->available_stock,
                    'last_seen_at' => now(),
                ]);

                $forecast = $this->reports->productForecast($product);
                $suggest = max($forecast->suggest, $missing);

                $this->bale->notifyManagers(implode("\n", [
                    '🔴 تقاضای ازدست‌رفته',
                    "کالا: {$product->name} ({$product->sku})",
                    'مشتری فروشگاه '.Fa::number($row['requested']).' عدد خواست، ولی فقط '.Fa::number(max($row['available_stock'], 0)).' عدد قابل فروش بود و سفارش رد شد.',
                    $this->stockLine($product),
                    'پیشنهاد سفارش: '.Fa::number($suggest).' عدد',
                ]), $this->buttons($product));
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function lowStock(Product $product): void
    {
        $exists = StockAlert::open()->where('product_id', $product->id)->where('type', StockAlert::LOW_STOCK)->exists();
        if ($exists) {
            return;
        }

        StockAlert::create([
            'product_id' => $product->id,
            'type' => StockAlert::LOW_STOCK,
            'available_at_alert' => $product->available_stock,
            'last_seen_at' => now(),
        ]);

        $forecast = $this->reports->productForecast($product);
        $lines = [
            $product->available_stock <= 0 ? '⛔ کالا ناموجود شد' : '🟠 کمبود موجودی',
            "کالا: {$product->name} ({$product->sku})",
            $this->stockLine($product),
        ];
        if ($forecast->daysLeft !== null) {
            $lines[] = 'با روند فروش ۳۰ روز اخیر حدود '.Fa::number((int) floor($forecast->daysLeft)).' روز دیگر تمام می‌شود.';
        }
        $lines[] = 'پیشنهاد سفارش: '.Fa::number($forecast->suggest).' عدد';

        $this->bale->notifyManagers(implode("\n", $lines), $this->buttons($product));
    }

    private function resolve(Product $product): void
    {
        StockAlert::open()
            ->where('product_id', $product->id)
            ->where(function ($q) use ($product) {
                $q->where('type', StockAlert::LOST_DEMAND);
                if ($product->available_stock > $product->min_stock) {
                    $q->orWhere('type', StockAlert::LOW_STOCK);
                }
            })
            ->update(['status' => 'resolved', 'resolved_at' => now()]);
    }

    private function stockLine(Product $product): string
    {
        return 'قابل فروش: '.Fa::number($product->available_stock)
            .' | رزروشده: '.Fa::number($product->reserved_stock)
            .' | حداقل: '.Fa::number($product->min_stock);
    }

    // دکمه زیر هشدار: ثبت ورود همین کالا از داخل بله
    private function buttons(Product $product): array
    {
        return [[['text' => '📥 ثبت ورود این کالا', 'callback_data' => 'in:'.$product->id]]];
    }
}
