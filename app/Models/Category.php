<?php

namespace App\Models;

use App\Services\SyncService;
use Illuminate\Database\Eloquent\Model;

class Category extends Model
{
    protected $fillable = ['name', 'description', 'is_active'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'store_is_active' => 'boolean',
            'store_status_changed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // دسته جدید: فروشگاه هم باید بداند (حتی قبل از اینکه کالایی در آن باشد)
        static::created(fn (Category $category) => app(SyncService::class)->recordCategory($category, SyncService::CATEGORY_CREATED));

        // اگر نام دسته عوض شود یا غیرفعال شود، اطلاعات همه کالاهایش در فروشگاه هم باید عوض شود.
        // پس updated_at کالاها را به‌روز می‌کنیم تا با updated_since (و بعداً وب‌هوک) به فروشگاه برسند.
        static::updated(function (Category $category) {
            $sync = app(SyncService::class);

            // اول خود دسته (تا دسته بدون کالا هم به فروشگاه برسد)
            $sync->recordCategory($category, SyncService::CATEGORY_UPDATED);

            // غیرفعال شدن دسته: کالاهای فعالش هم غیرفعال و علامت‌گذاری می‌شوند.
            // فعال شدن دوباره: فقط همان‌هایی برمی‌گردند که به خاطر دسته غیرفعال شده بودند.
            if ($category->wasChanged('is_active')) {
                if ($category->is_active) {
                    $category->products()->where('deactivated_by_category', true)
                        ->update(['is_active' => true, 'deactivated_by_category' => false]);
                } else {
                    $category->products()->where('is_active', true)
                        ->update(['is_active' => false, 'deactivated_by_category' => true]);
                }
            }

            $category->products()->update(['updated_at' => now()]);

            // و برای هر کالای این دسته، رویداد «تغییر کالا» برای ارسال به فروشگاه ثبت می‌شود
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