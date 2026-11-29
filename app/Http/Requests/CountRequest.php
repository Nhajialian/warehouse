<?php

namespace App\Http\Requests;

use App\Models\InventoryTransactionItem;
use App\Models\Product;
use App\Support\Fa;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * بررسی فرم شمارش موجودی.
 * counts[شناسه کالا] = عدد شمارش‌شده؛ خانه خالی یعنی «این کالا شمارش نشد».
 */
class CountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;   // دسترسی نقش را middleware مسیر کنترل می‌کند
    }

    // ارقام فارسی و جداکننده‌ها را به عدد لاتین تبدیل می‌کنیم؛ خانه خالی حذف می‌شود
    protected function prepareForValidation(): void
    {
        $counts = collect($this->input('counts', []))
            ->map(fn ($value) => trim(str_replace(
                [',', '٬', ' ', '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹', '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'],
                ['', '', '', '0', '1', '2', '3', '4', '5', '6', '7', '8', '9', '0', '1', '2', '3', '4', '5', '6', '7', '8', '9'],
                (string) $value
            )))
            ->reject(fn ($value) => $value === '');

        $this->merge(['counts' => $counts->all()]);
    }

    public function rules(): array
    {
        return [
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')],
            'counts' => ['required', 'array', 'min:1'],
            'counts.*' => ['integer', 'min:0', 'max:1000000'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    // شمارش کمتر از رزرو فعال ممکن نیست: آن مقدار برای سفارش‌ها کنار گذاشته شده و
    // موجودی کل نمی‌تواند کمتر از رزرو شود. اول باید وضعیت آن سفارش‌ها روشن شود.
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $products = Product::whereIn('id', array_keys($this->input('counts')))->get()->keyBy('id');

                // کالاهایی که سند اصلاحِ «در انتظار تأیید» دارند
                $pending = InventoryTransactionItem::whereIn('product_id', $products->keys())
                    ->whereHas('transaction', fn ($q) => $q->where('status', 'pending_approval')
                        ->whereHas('type', fn ($t) => $t->whereIn('code', ['adjustment_increase', 'adjustment_decrease'])))
                    ->pluck('product_id')
                    ->flip();

                foreach ($this->input('counts') as $id => $counted) {
                    $product = $products->get($id);
                    if (! $product) {
                        $validator->errors()->add("counts.$id", __('کالا پیدا نشد.'));
                    } elseif ((int) $counted !== $product->physical_stock && $pending->has($product->id)) {
                        // ثبت دوباره یعنی همان اختلاف دو بار روی موجودی اعمال شود
                        $validator->errors()->add("counts.$id", __('برای این کالا یک سند اصلاح در انتظار تأیید است؛ اول باید تأیید یا رد شود.'));
                    } elseif ((int) $counted < $product->reserved_stock) {
                        $validator->errors()->add("counts.$id", __('کمتر از رزرو فعال (:n) است؛ اول سفارش‌های رزروشده این کالا را بررسی کنید.', [
                            'n' => Fa::number($product->reserved_stock),
                        ]));
                    }
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'counts.required' => __('هنوز هیچ کالایی شمارش نشده است.'),
            'counts.min' => __('هنوز هیچ کالایی شمارش نشده است.'),
            'counts.*.integer' => __('عدد شمارش باید عدد صحیح باشد.'),
            'counts.*.min' => __('عدد شمارش نمی‌تواند منفی باشد.'),
        ];
    }
}