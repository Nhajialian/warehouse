<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    protected $fillable = [
        'sku', 'external_id', 'name', 'description', 'image_url', 'price',
        'category_id', 'unit_id', 'physical_stock', 'reserved_stock', 'min_stock', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'physical_stock' => 'integer',
            'reserved_stock' => 'integer',
            'min_stock' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    // موجودی قابل فروش ذخیره نمی‌شود؛ هر بار محاسبه می‌شود: فیزیکی − رزروشده
    protected function availableStock(): Attribute
    {
        return Attribute::get(fn () => $this->physical_stock - $this->reserved_stock);
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function unit()
    {
        return $this->belongsTo(Unit::class);
    }

    public function movements()
    {
        return $this->hasMany(StockMovement::class);
    }
}