<?php

namespace App\Http\Requests;

use App\Models\Category;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ProductRequest extends FormRequest
{
    // حداکثر تعداد تصویر برای هر کالا
    public const MAX_IMAGES = 8;

    public function authorize(): bool
    {
        // دسترسی نقش را middleware مسیر کنترل می‌کند
        return true;
    }

    // قبل از اعتبارسنجی: رقم فارسی را انگلیسی می‌کند و جداکننده هزارگان را برمی‌دارد (۱۰٬۰۰۰ ← 10000)
    protected function prepareForValidation(): void
    {
        $clean = fn ($value) => $value === null ? null : str_replace(
            [',', '٬', ' ', '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹', '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'],
            ['', '', '', '0', '1', '2', '3', '4', '5', '6', '7', '8', '9', '0', '1', '2', '3', '4', '5', '6', '7', '8', '9'],
            (string) $value
        );

        $this->merge([
            'price' => $clean($this->input('price')),
            'discount_percent' => $clean($this->input('discount_percent')) ?: 0,
            'min_stock' => $clean($this->input('min_stock')),
        ]);
    }

    public function rules(): array
    {
        $isEdit = $this->route('product') !== null;

        return [
            // کد کالا فقط هنگام ایجاد گرفته می‌شود؛ بعد از آن ثابت است چون سامانه‌های متصل کالا را با آن می‌شناسند
            'sku' => $isEdit ? ['prohibited'] : ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9\-]+$/', Rule::unique('products', 'sku')],
            'name' => ['required', 'string', 'max:255'],
            'brand' => ['nullable', 'string', 'max:100'],
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')],
            'unit_id' => ['required', 'integer', Rule::exists('units', 'id')],
            'short_description' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'price' => ['required', 'integer', 'min:0', 'max:999999999999'],
            'discount_percent' => ['integer', 'min:0', 'max:99'],
            'min_stock' => ['required', 'integer', 'min:0', 'max:1000000'],
            'is_active' => ['boolean'],

            // تصاویر تازه
            'images' => ['nullable', 'array', 'max:' . self::MAX_IMAGES],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            // تصاویری که باید حذف شوند و تصویر اصلی (شناسه تصاویر موجود)
            'remove_images' => ['nullable', 'array'],
            'remove_images.*' => ['integer'],
            'main_image' => ['nullable', 'integer'],

            // مشخصات فنی: هر ردیف نام و مقدار؛ ردیف کاملاً خالی نادیده گرفته می‌شود
            'specs' => ['nullable', 'array', 'max:30'],
            'specs.*.name' => ['nullable', 'string', 'max:100', 'required_with:specs.*.value', 'distinct:ignore_case'],
            'specs.*.value' => ['nullable', 'string', 'max:255', 'required_with:specs.*.name'],
        ];
    }

    // بررسی تعداد کل تصاویر: موجود − حذف‌شده + تازه
    public function after(): array
    {
        return [
            function (Validator $validator) {
                $product = $this->route('product');

                if ($this->boolean('is_active')
                    && Category::whereKey($this->input('category_id'))->where('is_active', false)->exists()) {
                    $validator->errors()->add('is_active', __('دسته این کالا غیرفعال است؛ اول دسته را فعال کنید.'));
                }
                $current = $product ? $product->images()->whereNotIn('id', $this->input('remove_images', []))->count() : 0;
                $new = count($this->file('images', []));

                if ($current + $new > self::MAX_IMAGES) {
                    $validator->errors()->add('images', __('هر کالا حداکثر :max تصویر می‌تواند داشته باشد.', ['max' => self::MAX_IMAGES]));
                }
            },
        ];
    }

    // فیلدهای خود جدول products
    public function productData(): array
    {
        return $this->safe()->only([
            'sku', 'name', 'brand', 'category_id', 'unit_id', 'short_description',
            'description', 'price', 'discount_percent', 'min_stock', 'is_active',
        ]);
    }

    // ردیف‌های مشخصات فنی، بدون ردیف‌های خالی
    public function specifications(): array
    {
        return collect($this->validated('specs', []))
            ->map(fn ($row) => ['name' => trim((string) ($row['name'] ?? '')), 'value' => trim((string) ($row['value'] ?? ''))])
            ->filter(fn ($row) => $row['name'] !== '' && $row['value'] !== '')
            ->values()
            ->all();
    }

    public function messages(): array
    {
        return [
            'sku.required' => __('کد کالا (SKU) را بنویسید.'),
            'sku.regex' => __('کد کالا فقط حروف انگلیسی، عدد و خط تیره می‌تواند داشته باشد.'),
            'sku.unique' => __('کالایی با این کد وجود دارد.'),
            'sku.prohibited' => __('کد کالا بعد از ثبت قابل تغییر نیست.'),
            'name.required' => __('نام کالا را بنویسید.'),
            'category_id.required' => __('دسته کالا را انتخاب کنید.'),
            'unit_id.required' => __('واحد شمارش را انتخاب کنید.'),
            'price.required' => __('قیمت را بنویسید.'),
            'price.integer' => __('قیمت باید عدد صحیح (ریال) باشد.'),
            'discount_percent.max' => __('درصد تخفیف بین ۰ تا ۹۹ است.'),
            'discount_percent.min' => __('درصد تخفیف بین ۰ تا ۹۹ است.'),
            'discount_percent.integer' => __('درصد تخفیف باید عدد صحیح باشد.'),
            'min_stock.required' => __('حداقل موجودی را بنویسید (صفر یعنی بدون هشدار).'),
            'images.max' => __('هر کالا حداکثر :max تصویر می‌تواند داشته باشد.'),
            'images.*.image' => __('فایل انتخاب‌شده تصویر نیست.'),
            'images.*.mimes' => __('تصویر باید JPG، PNG یا WEBP باشد.'),
            'images.*.max' => __('حجم هر تصویر حداکثر ۲ مگابایت است.'),
            'specs.*.name.required_with' => __('نام ویژگی را بنویسید.'),
            'specs.*.value.required_with' => __('مقدار ویژگی را بنویسید.'),
            'specs.*.name.distinct' => __('نام ویژگی تکراری است.'),
        ];
    }
}