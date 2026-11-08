<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        // دسترسی نقش را middleware مسیر کنترل می‌کند
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => [
                'required', 'string', 'max:100',
                // هنگام ویرایش، نام خود همین دسته تکراری حساب نشود
                Rule::unique('categories', 'name')->ignore($this->route('category')),
            ],
            'description' => ['nullable', 'string', 'max:500'],
            'is_active' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => __('نام دسته را بنویسید.'),
            'name.max' => __('نام دسته حداکثر ۱۰۰ کاراکتر است.'),
            'name.unique' => __('دسته‌ای با این نام وجود دارد.'),
            'description.max' => __('توضیح حداکثر ۵۰۰ کاراکتر است.'),
        ];
    }
}