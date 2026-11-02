<?php

namespace App\Models;

use App\Services\SyncService;
use Illuminate\Database\Eloquent\Model;

class ProductSpecification extends Model
{
    protected $fillable = ['name', 'value', 'sort_order'];

    protected static function booted(): void
    {
        // هر تغییر در مشخصات یعنی کالا تغییر کرده است
        static::saved(fn (self $model) => $model->markProductAsChanged());
        static::deleted(fn (self $model) => $model->markProductAsChanged());
    }

    // updated_at کالا را به‌روز می‌کند (برای updated_since) و تغییر را برای ارسال به فروشگاه ثبت می‌کند
    private function markProductAsChanged(): void
    {
        $product = $this->product;
        $product->updated_at = now();
        $product->saveQuietly();   // بدون اجرای رویدادهای کالا، تا رویداد تکراری ثبت نشود

        app(SyncService::class)->record($product, SyncService::PRODUCT_UPDATED);
    }

    protected function casts(): array
    {
        return ['sort_order' => 'integer'];
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}