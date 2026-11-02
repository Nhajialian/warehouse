<?php

namespace App\Models;

use App\Services\SyncService;
use Illuminate\Database\Eloquent\Model;

class Category extends Model
{
    protected $fillable = ['name', 'description', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        // اگر نام دسته عوض شود یا غیرفعال شود، اطلاعات همه کالاهایش در فروشگاه هم باید عوض شود.
        // پس updated_at کالاها را به‌روز می‌کنیم تا با updated_since (و بعداً وب‌هوک) به فروشگاه برسند.
        static::updated(function (Category $category) {
            $category->products()->update(['updated_at' => now()]);

            // و برای هر کالای این دسته، رویداد «تغییر کالا» برای ارسال به فروشگاه ثبت می‌شود
            $sync = app(SyncService::class);
            foreach ($category->products()->get() as $product) {
                $sync->record($product, SyncService::PRODUCT_UPDATED);
            }
        });
    }

    public function products()
    {
        return $this->hasMany(Product::class);
    }
}