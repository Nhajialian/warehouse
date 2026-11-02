<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * شکل خروجی کالا در API.
 * فقط فیلدهایی که فروشگاه لازم دارد؛ موجودی فیزیکی و رزروشده عمداً نمی‌آیند.
 */
class ProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        // آدرس کامل همه تصاویر، به ترتیب نمایش
        $images = $this->images->map(fn ($image) => $image->url)->values();

        return [
            'sku' => $this->sku,
            'name' => $this->name,
            'brand' => $this->brand,
            'short_description' => $this->short_description,
            'description' => $this->description,
            'category' => [
                'id' => $this->category->id,
                'name' => $this->category->name,
                'is_active' => $this->category->is_active,
            ],
            'unit' => $this->unit->name,
            'price' => (int) round((float) $this->price),   // قیمت پایه، ریال، عدد صحیح
            'discount_percent' => $this->discount_percent,  // ۰ یعنی بدون تخفیف
            'final_price' => $this->final_price,            // قیمتی که مشتری می‌پردازد,   // ریال، عدد صحیح
            'image_url' => $images->first(),                 // تصویر اصلی (برای سازگاری)
            'images' => $images,
            // در کد «specifications» است، در API «attributes» (طبق قرارداد با فروشگاه)
            'attributes' => $this->specifications->map(fn ($spec) => [
                'name' => $spec->name,
                'value' => $spec->value,
            ])->values(),
            'is_active' => $this->is_active,
            'available_stock' => $this->available_stock,
            'updated_at' => $this->updated_at?->toIso8601ZuluString(),
        ];
    }
}