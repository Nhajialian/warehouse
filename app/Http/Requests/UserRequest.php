<?php

namespace App\Http\Requests;

use App\Models\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

class UserRequest extends FormRequest
{
    public function authorize(): bool
    {
        // دسترسی نقش را middleware مسیر کنترل می‌کند (فقط مدیر سیستم)
        return true;
    }

    // ایمیل را قبل از بررسی تمیز می‌کنیم تا «Ali@Mail.com » و «ali@mail.com» یکی حساب شوند
    protected function prepareForValidation(): void
    {
        $this->merge(['email' => mb_strtolower(trim((string) $this->input('email')))]);
    }

    public function rules(): array
    {
        $user = $this->route('user');   // هنگام ایجاد null است

        return [
            'name' => ['required', 'string', 'max:100'],
            'email' => [
                'required', 'email', 'max:150',
                // هنگام ویرایش، ایمیل خود همین کاربر تکراری حساب نشود
                Rule::unique('users', 'email')->ignore($user),
            ],
            'role_id' => ['required', Rule::exists('roles', 'id')],
            'is_active' => ['boolean'],
            // رمز فقط هنگام ساختن کاربر؛ تغییر رمز بعدی از فرم جداگانه «بازنشانی رمز» است
            'password' => $user ? ['prohibited'] : ['required', 'confirmed', Password::min(8)],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $user = $this->route('user');
            if (! $user || $validator->errors()->isNotEmpty()) {
                return;
            }

            $newRole = Role::find($this->input('role_id'));
            $willBeActive = $this->boolean('is_active');

            // مدیر سیستم نمی‌تواند نقش خودش را عوض یا خودش را غیرفعال کند (قفل شدن بیرون از سامانه)
            if ($user->is($this->user())) {
                if ($newRole->id !== $user->role_id) {
                    $validator->errors()->add('role_id', __('نقش حساب خودتان را نمی‌توانید تغییر دهید.'));
                }
                if (! $willBeActive) {
                    $validator->errors()->add('is_active', __('حساب خودتان را نمی‌توانید غیرفعال کنید.'));
                }

                return;
            }

            // سامانه همیشه باید حداقل یک مدیر سیستم فعال داشته باشد
            $losesAdmin = $user->role->name === 'system_admin' && $user->is_active
                && ($newRole->name !== 'system_admin' || ! $willBeActive);

            if ($losesAdmin && $user->isLastActiveAdmin()) {
                $validator->errors()->add('role_id', __('این تنها مدیر سیستم فعال است؛ اول یک مدیر سیستم دیگر بسازید.'));
            }
        }];
    }

    public function messages(): array
    {
        return [
            'name.required' => __('نام کاربر را بنویسید.'),
            'name.max' => __('نام حداکثر ۱۰۰ کاراکتر است.'),
            'email.required' => __('ایمیل را بنویسید.'),
            'email.email' => __('ایمیل معتبر نیست.'),
            'email.unique' => __('کاربری با این ایمیل وجود دارد.'),
            'role_id.required' => __('نقش کاربر را انتخاب کنید.'),
            'role_id.exists' => __('نقش انتخاب‌شده معتبر نیست.'),
            'password.required' => __('رمز عبور را وارد کنید.'),
            'password.confirmed' => __('تکرار رمز عبور با خودش یکی نیست.'),
            'password.min' => __('رمز عبور باید حداقل ۸ کاراکتر باشد.'),
        ];
    }
}