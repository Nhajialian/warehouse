<?php

namespace App\Http\Controllers;

use App\Http\Requests\DocumentRequest;
use App\Models\TransactionType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DocumentApprovalController extends Controller
{
    // فروش اینترنتی فقط هنگام نهایی‌سازی رزرو ثبت می‌شود.
    private const CODES = [
        ...DocumentRequest::RECEIPT_TYPES, ...DocumentRequest::ISSUE_TYPES,
        'adjustment_increase', 'adjustment_decrease',
    ];

    private function types(): Builder
    {
        return TransactionType::whereIn('code', self::CODES)
            ->where('is_active', true)->orderBy('id');
    }

    private function snapshot(Collection $types): string
    {
        return $types->map(fn ($type) => $type->code.'='.(int) $type->requires_approval)->implode(',');
    }

    public function edit()
    {
        $types = $this->types()->get();

        return view('documents.approval', [
            'types' => $types,
            'snapshot' => $this->snapshot($types),
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'snapshot' => ['required', 'string'],
            'automatic' => ['required', 'array:'.implode(',', self::CODES)],
            'automatic.*' => ['required', 'boolean'],
        ], [
            'snapshot.required' => __('صفحه را دوباره باز کنید.'),
            'automatic.required' => __('تنظیمات را برای تمام انواع سند ارسال کنید.'),
            'automatic.array' => __('نوع سند معتبر نیست.'),
            'automatic.*.required' => __('وضعیت تأیید یکی از سندها مشخص نشده است.'),
            'automatic.*.boolean' => __('مقدار تأیید خودکار معتبر نیست.'),
        ]);

        DB::transaction(function () use ($data) {
            $types = $this->types()->lockForUpdate()->get();
            $values = $data['automatic'];

            // فرم قدیمی یا ناقص نباید تنظیم مدیر دیگری را بازنویسی کند.
            if ($data['snapshot'] !== $this->snapshot($types)
                || count($values) !== $types->count()
                || array_diff($types->pluck('code')->all(), array_keys($values))) {
                throw ValidationException::withMessages([
                    'automatic' => __('تنظیمات تغییر کرده یا فرم ناقص است. چیزی ذخیره نشد. مقادیر فعلی را دوباره بررسی کنید.'),
                ]);
            }

            foreach ($types as $type) {
                $type->requires_approval = ! $values[$type->code];
                if ($type->isDirty('requires_approval')) {
                    $type->save();
                }
            }
        }, 3);

        return to_route('documents.approval.edit')
            ->with('success', __('تنظیمات ذخیره شد. روش تأیید اسناد جدید اپراتورها به‌روز شد.'));
    }
}
