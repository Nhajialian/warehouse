<?php

namespace App\Models;

use App\Services\StockAlertService;
use App\Services\SyncService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    protected $fillable = [
        'sku', 'external_id', 'name', 'brand', 'short_description', 'description', 'price','discount_percent',
        'category_id', 'unit_id', 'min_stock', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'discount_percent' => 'integer',
            'physical_stock' => 'integer',
            'reserved_stock' => 'integer',
            'min_stock' => 'integer',
            'is_active' => 'boolean',
            'deactivated_by_category' => 'boolean',
            'store_is_active' => 'boolean',
            'store_status_changed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // هر تغییر کالا یا موجودی، برای ارسال به فروشگاه در sync_events ثبت می‌شود
        static::created(fn (Product $product) => app(SyncService::class)->record($product, SyncService::PRODUCT_CREATED));
        static::updated(function (Product $product) {
            app(SyncService::class)->productUpdated($product);
            // نوآوری: هشدار کمبود موجودی برای مدیر انبار (و رفع هشدار با ورود کالا)
            app(StockAlertService::class)->productChanged($product);
        });
    }

    /** وضعیت کم‌موجودی برای شمارش و فیلتر. کالای ناموجود در فهرست نیاز به تأمین باقی می‌ماند. */
    public function scopeLowStockOnly(Builder $query): Builder
    {
        return $query->whereRaw('physical_stock - reserved_stock > 0')
            ->whereRaw('physical_stock - reserved_stock <= min_stock');
    }

    // موجودی قابل فروش ذخیره نمی‌شود؛ هر بار محاسبه می‌شود: فیزیکی − رزروشده
    protected function availableStock(): Attribute
    {
        return Attribute::get(fn () => $this->physical_stock - $this->reserved_stock);
    }
        // قیمت نهایی بعد از تخفیف (ریال، عدد صحیح). ذخیره نمی‌شود؛ هر بار محاسبه می‌شود.
    // مثال: ۱۵۰٬۰۰۰ با ۱۰٪ تخفیف = ۱۳۵٬۰۰۰
    protected function finalPrice(): Attribute
    {
        return Attribute::get(fn () => (int) round((float) $this->price * (100 - $this->discount_percent) / 100));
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

    // تصاویر به ترتیب نمایش؛ اولی تصویر اصلی است
    public function images()
    {
        return $this->hasMany(ProductImage::class)->orderBy('sort_order')->orderBy('id');
    }

    // مشخصات فنی (حجم، وزن، رایحه و...)
    // نام «attributes» را عمداً استفاده نکردیم، چون Eloquent آن را برای ستون‌های مدل رزرو کرده است
    public function specifications()
    {
        return $this->hasMany(ProductSpecification::class)->orderBy('sort_order')->orderBy('id');
    }
}