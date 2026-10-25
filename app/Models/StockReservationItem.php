<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockReservationItem extends Model
{
    protected $fillable = ['stock_reservation_id', 'product_id', 'quantity'];

    protected function casts(): array
    {
        return ['quantity' => 'integer'];
    }

    public function reservation()
    {
        return $this->belongsTo(StockReservation::class, 'stock_reservation_id');
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}