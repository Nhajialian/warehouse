<?php

namespace App\Http\Requests;

use App\Models\Product;
use App\Services\StockService;
use App\Support\Fa;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class DocumentRequest extends FormRequest
{
    // نوع سندهایی که در پنل دستی ثبت می‌شوند.
    // «فروش اینترنتی» فقط از راه API ساخته می‌شود و «اصلاح موجودی» از صفحه شمارش موجودی.
    public const RECEIPT_TYPES = ['purchase_receipt'];
    public const ISSUE_TYPES = ['offline_sale', 'internal_use', 'damage', 'transfer_out'];

    public function authorize(): bool
    {
        return true;   // دسترسی نقش را middleware مسیر کنترل می‌کند
    }

    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in([...self::RECEIPT_TYPES, ...self::ISSUE_TYPES])],
            'counterparty' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.product_id' => ['required', 'integer', 'distinct', Rule::exists('products', 'id')],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:100000'],
        ];
    }

    // برای خروج: تعداد هر قلم نباید از موجودی قابل فروش بیشتر باشد.
    // (بررسی نهایی با قفل ردیف موقع تأیید در StockService انجام می‌شود؛ این فقط پیام زودهنگام و خواناست.)
    public function after(): array
    {
        return [
            // کالای غیرفعال: ورود کالا و فروش حضوری ندارد
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty() || ! in_array($this->input('type'), StockService::BLOCKED_FOR_INACTIVE, true)) {
                    return;
                }

                $inactive = Product::whereIn('id', collect($this->input('items'))->pluck('product_id'))
                    ->where('is_active', false)->pluck('name', 'id');

                foreach ($this->input('items') as $i => $item) {
                    if ($inactive->has((int) $item['product_id'])) {
                        $validator->errors()->add("items.$i.product_id", __('«:name» غیرفعال است؛ ورود کالا و فروش حضوری برایش ثبت نمی‌شود.', [
                            'name' => $inactive[(int) $item['product_id']],
                        ]));
                    }
                }
            },
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty() || ! in_array($this->input('type'), self::ISSUE_TYPES, true)) {
                    return;
                }

                $products = Product::whereIn('id', collect($this->input('items'))->pluck('product_id'))->get()->keyBy('id');

                foreach ($this->input('items') as $i => $item) {
                    $product = $products->get($item['product_id']);
                    if ($product && (int) $item['quantity'] > $product->available_stock) {
                        $validator->errors()->add("items.$i.quantity", __('بیشتر از موجودی قابل فروش «:name» است (قابل فروش: :n).', [
                            'name' => $product->name,
                            'n' => Fa::number($product->available_stock),
                        ]));
                    }
                }
            },
        ];
    }

    // اقلام به شکلی که StockService می‌خواهد
    public function documentItems(): array
    {
        return collect($this->validated('items'))
            ->map(fn ($item) => ['product_id' => (int) $item['product_id'], 'quantity' => (int) $item['quantity']])
            ->values()
            ->all();
    }

    public function messages(): array
    {
        return [
            'type.required' => __('نوع عملیات را انتخاب کنید.'),
            'type.in' => __('این نوع عملیات از پنل قابل ثبت نیست.'),
            'items.required' => __('حداقل یک کالا به سند اضافه کنید.'),
            'items.min' => __('حداقل یک کالا به سند اضافه کنید.'),
            'items.max' => __('هر سند حداکثر ۵۰ قلم کالا دارد.'),
            'items.*.product_id.distinct' => __('هر کالا فقط یک‌بار در سند می‌آید.'),
            'items.*.product_id.exists' => __('کالا پیدا نشد.'),
            'items.*.quantity.required' => __('تعداد را بنویسید.'),
            'items.*.quantity.integer' => __('تعداد باید عدد صحیح باشد.'),
            'items.*.quantity.min' => __('تعداد باید حداقل ۱ باشد.'),
        ];
    }
}