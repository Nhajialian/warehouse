<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * هشدار تأمین موجودی.
 * از هر نوع، برای هر کالا حداکثر یک هشدار «باز» داریم؛ تکرارها فقط شمارنده را بالا می‌برند.
 * هشدار کمبود با عبور موجودی قابل فروش از حداقل و تقاضای ازدست‌رفته با افزایش موجودی فیزیکی رفع می‌شود.
 */
class StockAlert extends Model
{
    public const LOW_STOCK = 'low_stock';
    public const LOST_DEMAND = 'lost_demand';

    public const LABELS = [
        self::LOW_STOCK => 'کمبود موجودی',
        self::LOST_DEMAND => 'تقاضای ازدست‌رفته',
    ];

    protected $fillable = [
        'product_id', 'type', 'status', 'hits', 'lost_quantity',
        'available_at_alert', 'last_seen_at', 'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'hits' => 'integer',
            'lost_quantity' => 'integer',
            'available_at_alert' => 'integer',
            'last_seen_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function scopeOpen(Builder $query): void
    {
        $query->where('status', 'open');
    }

    public function label(): string
    {
        return self::LABELS[$this->type] ?? $this->type;
    }
}
