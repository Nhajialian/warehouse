<?php

namespace App\Http\Requests;

use Illuminate\Validation\Validator;

trait ValidatesAppCatalog
{
    /** فقط وضعیت صریح ارسال می‌شود. تکرار PATCH نباید وضعیت را برعکس کند. */
    protected function catalogRules(array $rules): array
    {
        if ($this->isMethod('PATCH')) {
            return ['is_active' => ['required', 'boolean:strict']];
        }

        $rules['is_active'] = ['boolean:strict'];

        return $rules;
    }

    /** فیلد خارج از قرارداد، حتی موجودی صفر، نباید بی‌صدا پذیرفته شود. */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                foreach (array_keys(array_diff_key($this->all(), $validator->getRules())) as $key) {
                    $validator->errors()->add((string) $key, match ($key) {
                        'sku' => 'کد کالا بعد از ثبت قابل تغییر نیست.',
                        'physical_stock', 'reserved_stock', 'available_stock', 'initial_stock', 'stock', 'quantity' => 'موجودی در فرم کالا قابل ثبت نیست. موجودی اولیه را با سند ورود ثبت کنید.',
                        default => 'ارسال این فیلد در این درخواست مجاز نیست.',
                    });
                }
            },
        ];
    }
}
