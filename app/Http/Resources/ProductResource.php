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
        return [
            'sku' => $this->sku,
            'name' => $this->name,
            'description' => $this->description,
            'category' => [
                'id' => $this->category->id,
                'name' => $this->category->name,
            ],
            'unit' => $this->unit->name,
            'price' => (int) round((float) $this->price),   // ریال، عدد صحیح
            'image_url' => $this->image_url,
            'is_active' => $this->is_active,
            'available_stock' => $this->available_stock,
            'updated_at' => $this->updated_at?->toIso8601ZuluString(),
        ];
    }
}