<?php

namespace App\Http\Requests;

use App\Models\Product;

/**
 * ثبت سند از راه API اپ.
 * قواعد همان فرم پنل است (DocumentRequest)؛ تفاوت فقط این است که اپ کالا را با کد کالا (sku) می‌فرستد
 * و ما قبل از اعتبارسنجی آن را به شناسه داخلی کالا (product_id) تبدیل می‌کنیم.
 */
class AppDocumentRequest extends DocumentRequest
{
    protected function prepareForValidation(): void
    {
        $items = $this->input('items');

        if (! is_array($items)) {
            return;
        }

        $skus = collect($items)
            ->map(fn ($item) => is_array($item) ? ($item['sku'] ?? null) : null)
            ->filter(fn ($sku) => is_string($sku) && $sku !== '')
            ->all();
        $ids = Product::whereIn('sku', $skus)->pluck('id', 'sku');

        foreach ($items as $i => $item) {
            if (is_array($item)) {
                $items[$i]['product_id'] = is_string($item['sku'] ?? null) ? ($ids[$item['sku']] ?? null) : null;
            }
        }

        $this->merge(['items' => $items]);
    }

    public function rules(): array
    {
        return parent::rules() + [
            'items.*.sku' => ['required', 'string', 'max:64'],
        ];
    }

    public function messages(): array
    {
        return parent::messages() + [
            'items.*.sku.required' => __('کد کالا (sku) را بنویسید.'),
            'items.*.product_id.required' => __('کالایی با این کد (sku) پیدا نشد.'),
        ];
    }
}
