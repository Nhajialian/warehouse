<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockReservation extends Model
{
    protected $fillable = [
        'api_client_id', 'external_order_id', 'idempotency_key', 'status',
        'expires_at', 'finalized_at', 'released_at',
    ];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'finalized_at' => 'datetime', 'released_at' => 'datetime'];
    }

    public function apiClient()
    {
        return $this->belongsTo(ApiClient::class);
    }

    public function items()
    {
        return $this->hasMany(StockReservationItem::class);
    }

    // سند خروجی که بعد از نهایی‌سازی ساخته می‌شود (برای رزروهای نهایی‌نشده خالی است)
    public function issueDocument()
    {
        return $this->hasOne(InventoryTransaction::class, 'reservation_id');
    }
}