<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class StockMovement extends Model
{
    // این جدول updated_at ندارد (گردش فقط اضافه می‌شود، ویرایش نمی‌شود)
    const UPDATED_AT = null;

    // نوع نمایشی هر گردش: کلید ← [عنوان فارسی، رنگ برچسب]
    // ستون movement_type فقط ۶ مقدار کلی دارد؛ برای نمایش دقیق‌تر، نوع سند (مثلاً ضایعات)
    // و وضعیت رزرو (منقضی یا آزادشده) هم در نظر گرفته می‌شود.
    public const KINDS = [
        'receipt' => ['ورود کالا', 'badge-success-soft'],
        'offline_sale' => ['فروش حضوری', 'badge-danger-soft'],
        'internal_use' => ['مصرف داخلی', 'badge-danger-soft'],
        'damage' => ['ضایعات', 'badge-danger-soft'],
        'transfer_out' => ['انتقال به انبار دیگر', 'badge-danger-soft'],
        'adjustment_increase' => ['اصلاح موجودی (افزایش)', 'badge-warning-soft'],
        'adjustment_decrease' => ['اصلاح موجودی (کاهش)', 'badge-warning-soft'],
        'reserve' => ['رزرو سفارش', 'badge-info-soft'],
        'release' => ['آزادسازی رزرو', 'badge-muted-soft'],
        'expire' => ['انقضای رزرو', 'badge-muted-soft'],
        'finalize' => ['فروش اینترنتی', 'badge-primary-soft'],
    ];

    protected $fillable = [
        'product_id', 'movement_type', 'on_hand_change', 'reserved_change',
        'on_hand_after', 'reserved_after', 'inventory_transaction_id',
        'stock_reservation_id', 'user_id', 'api_client_id',
    ];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function transaction()
    {
        return $this->belongsTo(InventoryTransaction::class, 'inventory_transaction_id');
    }

    public function reservation()
    {
        return $this->belongsTo(StockReservation::class, 'stock_reservation_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function apiClient()
    {
        return $this->belongsTo(ApiClient::class);
    }

    // نوع نمایشی این گردش (یکی از کلیدهای KINDS)
    public function kind(): string
    {
        return match ($this->movement_type) {
            'issue', 'adjustment' => $this->transaction?->type?->code ?? $this->movement_type,
            'release' => $this->reservation?->status === 'expired' ? 'expire' : 'release',
            default => $this->movement_type,
        };
    }

    // [عنوان، رنگ برچسب] برای نمایش
    public function kindLabel(): array
    {
        [$label, $class] = self::KINDS[$this->kind()] ?? [$this->movement_type, 'badge-muted-soft'];

        return [__($label), $class];
    }

    // فیلتر کوئری بر اساس نوع نمایشی؛ استفاده: StockMovement::ofKind('damage')
    public function scopeOfKind(Builder $query, string $kind): Builder
    {
        return match ($kind) {
            'receipt', 'reserve', 'finalize' => $query->where('movement_type', $kind),
            'release' => $query->where('movement_type', 'release')
                ->whereHas('reservation', fn ($q) => $q->where('status', '!=', 'expired')),
            'expire' => $query->where('movement_type', 'release')
                ->whereHas('reservation', fn ($q) => $q->where('status', 'expired')),
            default => $query->whereIn('movement_type', ['issue', 'adjustment'])
                ->whereHas('transaction.type', fn ($q) => $q->where('code', $kind)),
        };
    }
}