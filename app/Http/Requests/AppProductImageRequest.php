<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AppProductImageRequest extends FormRequest
{
    use ValidatesAppCatalog;

    public function rules(): array
    {
        return [
            'image' => [
                'bail', 'required', 'file', 'max:2048', 'image',
                'mimes:jpg,jpeg,png,webp', 'dimensions:min_width=1,min_height=1',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'image.required' => 'یک تصویر برای کالا انتخاب کنید.',
            'image.uploaded' => 'بارگذاری تصویر ناموفق بود. حجم مجاز حداکثر ۲ مگابایت است.',
            'image.file' => 'تصویر را به صورت یک فایل ارسال کنید.',
            'image.max' => 'حجم تصویر نباید بیشتر از ۲ مگابایت باشد.',
            'image.image' => 'فایل انتخاب‌شده تصویر نیست.',
            'image.mimes' => 'تصویر باید JPG، PNG یا WebP باشد.',
            'image.dimensions' => 'ابعاد تصویر معتبر نیست.',
        ];
    }
}
