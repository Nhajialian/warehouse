<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockMovement extends Model
{
    // این جدول updated_at ندارد (گردش فقط اضافه می‌شود، ویرایش نمی‌شود)
    const UPDATED_AT = null;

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
}