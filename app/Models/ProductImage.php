<?php

namespace App\Models;

use App\Services\SyncService;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProductImage extends Model
{
    protected $fillable = ['path', 'sort_order'];

    protected static function booted(): void
    {
        // هر تغییر در تصویر یعنی کالا تغییر کرده است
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

    // آدرس کامل و قابل دسترس تصویر برای فروشگاه
    protected function url(): Attribute
    {
        return Attribute::get(function () {
            // اگر path خودش یک آدرس کامل است، همان را برگردان
            if (Str::startsWith($this->path, ['http://', 'https://'])) {
                return $this->path;
            }

            /** @var \Illuminate\Filesystem\FilesystemAdapter $disk */
            $disk = Storage::disk('public');

            // مسیر نسبی (مثل products/drk-001-1.jpg) را به آدرس کامل تبدیل کن
            return $disk->url($this->path);
        });
    }
}