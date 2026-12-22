<?php

namespace App\Http\Controllers;

use App\Http\Requests\UserRequest;
use App\Models\Role;
use App\Models\User;
use App\Models\UserToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * مدیریت کاربران — فقط مدیر سیستم.
 * کاربر حذف نمی‌شود (اسناد و گردش‌ها به او ارجاع دارند)؛ به‌جای حذف غیرفعال می‌شود.
 */
class UserController extends Controller
{
    // فهرست کاربران با جستجو و فیلتر نقش
    public function index(Request $request)
    {
        $search = trim((string) $request->query('search'));
        $roleName = (string) $request->query('role');

        // کارت‌های بالای صفحه: تعداد کاربران هر نقش
        // حساب داخلی سامانه در شمارش نمی‌آید (کاربر واقعی نیست)
        $human = fn ($q) => $q->where('email', '!=', User::SYSTEM_EMAIL);
        $roles = Role::withCount([
            'users' => $human,
            'users as active_users_count' => fn ($q) => $human($q)->where('is_active', true),
        ])->orderBy('id')->get();

        $users = User::with('role')
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")))
            ->when($roleName !== '', fn ($q) => $q->whereHas('role', fn ($r) => $r->where('name', $roleName)))
            ->orderByDesc('is_active')
            ->orderBy('id')
            ->paginate(15)
            ->withQueryString();

        return view('users.index', compact('roles', 'users', 'search', 'roleName'));
    }

    // فرم کاربر جدید
    public function create()
    {
        $user = new User(['is_active' => true]);
        $roles = Role::orderBy('id')->get();

        return view('users.create', compact('user', 'roles'));
    }

    // ذخیره کاربر جدید (رمز با cast 'hashed' مدل خودکار هش می‌شود)
    public function store(UserRequest $request)
    {
        $user = User::create([
            'name' => $request->validated('name'),
            'email' => $request->validated('email'),
            'role_id' => $request->validated('role_id'),
            'is_active' => $request->boolean('is_active'),
            'password' => $request->validated('password'),
        ]);

        return redirect()->route('users.index')
            ->with('success', __('کاربر «:name» ساخته شد.', ['name' => $user->name]))
            ->with('highlight', $user->id);
    }

    // فرم ویرایش + فرم بازنشانی رمز
    public function edit(User $user)
    {
        if ($user->isSystemAccount()) {
            return $this->systemAccountLocked();
        }

        $roles = Role::orderBy('id')->get();

        return view('users.edit', compact('user', 'roles'));
    }

    // ذخیره تغییرات نام، ایمیل، نقش و وضعیت
    public function update(UserRequest $request, User $user)
    {
        if ($user->isSystemAccount()) {
            return $this->systemAccountLocked();
        }

        $this->updateAccount($user, [
            'name' => $request->validated('name'),
            'email' => $request->validated('email'),
            'role_id' => $request->validated('role_id'),
            'is_active' => $request->boolean('is_active'),
        ]);

        return redirect()->route('users.index')
            ->with('success', __('تغییرات کاربر «:name» ذخیره شد.', ['name' => $user->name]))
            ->with('highlight', $user->id);
    }

    // فعال یا غیرفعال کردن کاربر از خود جدول فهرست
    public function toggle(Request $request, User $user)
    {
        if ($user->isSystemAccount()) {
            return $this->systemAccountLocked();
        }

        if ($user->is($request->user())) {
            return back()->with('error', __('حساب خودتان را نمی‌توانید غیرفعال کنید.'));
        }

        if ($user->isLastActiveAdmin()) {
            return back()->with('error', __('این تنها مدیر سیستم فعال است؛ اول یک مدیر سیستم دیگر بسازید.'));
        }

        $this->updateAccount($user, ['is_active' => ! $user->is_active]);

        $message = $user->is_active
            ? __('حساب «:name» دوباره فعال شد.', ['name' => $user->name])
            : __('حساب «:name» غیرفعال شد و دیگر نمی‌تواند وارد سامانه شود.', ['name' => $user->name]);

        return redirect()->route('users.index', $request->only('search', 'role', 'page'))
            ->with('success', $message)
            ->with('highlight', $user->id);
    }

    // بازنشانی رمز کاربر توسط مدیر سیستم (کاربر رمز فعلی‌اش را فراموش کرده)
    public function resetPassword(Request $request, User $user)
    {
        if ($user->isSystemAccount()) {
            return $this->systemAccountLocked();
        }

        // رمز خود مدیر سیستم از صفحه «تغییر رمز عبور» با رمز فعلی عوض می‌شود
        if ($user->is($request->user())) {
            return redirect()->route('password.edit');
        }

        $validated = $request->validateWithBag('reset', [
            'new_password' => ['required', 'confirmed', Password::min(8)],
        ], [
            'new_password.required' => __('رمز عبور جدید را وارد کنید.'),
            'new_password.confirmed' => __('تکرار رمز عبور جدید با خودش یکی نیست.'),
            'new_password.min' => __('رمز عبور جدید باید حداقل ۸ کاراکتر باشد.'),
        ]);

        $this->updateAccount($user, ['password' => $validated['new_password']]);

        return redirect()->route('users.index')
            ->with('success', __('رمز عبور «:name» عوض شد. رمز جدید را به خود او بدهید.', ['name' => $user->name]))
            ->with('highlight', $user->id);
    }

    // حساب داخلی سامانه دست نمی‌خورد؛ اگر ایمیل یا نقشش عوض شود، ثبت فروش اینترنتی خطا می‌دهد
    // و اگر رمز بگیرد و فعال شود، کسی می‌تواند به نام سامانه وارد شود
    private function systemAccountLocked()
    {
        return redirect()->route('users.index')
            ->with('error', __('حساب داخلی سامانه قابل تغییر نیست؛ سند فروش اینترنتی به نام این حساب ثبت می‌شود.'));
    }

    private function updateAccount(User $user, array $attributes): void
    {
        DB::transaction(function () use ($user, $attributes) {
            $user->update($attributes);

            $passwordReset = $user->wasChanged('password');
            $reactivated = $user->wasChanged('is_active') && $user->is_active;

            // در زمان غیرفعالی، اپ خطای ۴۰۳ می‌گیرد. با فعال‌سازی، توکن قبلی نباید دوباره معتبر شود.
            if ($passwordReset || $reactivated) {
                UserToken::where('user_id', $user->id)->delete();
            }

            if ($passwordReset || ! $user->is_active) {
                $this->endSessions($user);
            }
        });
    }

    // بیرون کردن کاربر از همه نشست‌هایش (و باطل کردن «مرا به خاطر بسپار»)
    private function endSessions(User $user): void
    {
        $user->forceFill(['remember_token' => Str::random(60)])->saveQuietly();

        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
        }
    }
}