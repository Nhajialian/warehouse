<?php

namespace App\Http\Requests;

use Illuminate\Support\Arr;

class AppProductRequest extends ProductRequest
{
    use ValidatesAppCatalog;

    protected function prepareForValidation(): void
    {
        // ورودی اپ JSON است. فرم وب برای فیلدهای غایب مقدار می‌سازد و تخفیف را صفر می‌کند.
    }

    public function rules(): array
    {
        $fields = ['name', 'brand', 'category_id', 'unit_id', 'price', 'discount_percent',
            'min_stock', 'is_active', 'short_description', 'description'];
        if ($this->isMethod('POST')) {
            $fields[] = 'sku';
        }

        // همان محدودیت‌های عددی و طول متن پنل، بدون مجوز دستکاری عکس‌ها و ویژگی‌ها.
        $rules = Arr::only(parent::rules(), $fields);
        foreach (['price', 'discount_percent', 'min_stock', 'unit_id', 'category_id'] as $field) {
            $rules[$field] = array_map(fn ($rule) => $rule === 'integer' ? 'integer:strict' : $rule, $rules[$field]);
        }

        return $this->catalogRules($rules);
    }
}
