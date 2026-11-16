<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ApiClientRequest extends FormRequest
{
    public function authorize(): bool
    {
        // دسترسی نقش را middleware مسیر کنترل می‌کند (فقط مدیر سیستم)
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => mb_strtolower(trim((string) $this->input('name'))),
            'webhook_url' => trim((string) $this->input('webhook_url')) ?: null,
            'webhook_token' => trim((string) $this->input('webhook_token')) ?: null,
        ]);
    }

    public function rules(): array
    {
        return [
            // نام کوتاه لاتین؛ در دستورها و لاگ‌ها با همین نام شناخته می‌شود (مثلاً online-store)
            'name' => [
                'required', 'string', 'max:100', 'regex:/^[a-z0-9][a-z0-9-]*$/',
                Rule::unique('api_clients', 'name')->ignore($this->route('api_client')),
            ],
            'webhook_url' => ['nullable', 'url:http,https', 'max:500'],
            // خالی یعنی «توکن فعلی بماند»
            'webhook_token' => ['nullable', 'string', 'max:500'],
            'clear_webhook' => ['boolean'],
            'is_active' => ['boolean'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty() || $this->boolean('clear_webhook') || ! $this->input('webhook_url')) {
                return;
            }

            // آدرس وب‌هوک بدون توکن فایده ندارد: سایت مقابل درخواست بدون توکن را رد می‌کند
            $client = $this->route('api_client');
            $hasToken = $this->input('webhook_token') || ($client && $client->webhook_token);

            if (! $hasToken) {
                $validator->errors()->add('webhook_token', __('برای آدرس وب‌هوک، توکن سایت مقابل را هم وارد کنید.'));
            }
        }];
    }

    public function messages(): array
    {
        return [
            'name.required' => __('نام سامانه را بنویسید.'),
            'name.regex' => __('نام فقط حروف کوچک لاتین، عدد و خط تیره باشد؛ مثلاً online-store'),
            'name.unique' => __('سامانه‌ای با این نام وجود دارد.'),
            'webhook_url.url' => __('آدرس وب‌هوک باید با http:// یا https:// شروع شود.'),
            'webhook_url.max' => __('آدرس وب‌هوک حداکثر ۵۰۰ کاراکتر است.'),
        ];
    }
}