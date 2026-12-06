<?php

namespace App\Http\Controllers\Api\V1\App;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

/**
 * ورود و خروج کاربران پنل از راه API (برای اپ).
 */
class AuthController extends Controller
{
    /**
     * POST /api/v1/app/auth/login
     * ایمیل و رمز را می‌گیرد و یک توکن شخصی برمی‌گرداند. توکن فقط همین یک بار نمایش داده می‌شود.
     */
    public function login(Request $request)
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:190'],
            'password' => ['required', 'string', 'max:200'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $user = User::with('role')->where('email', $data['email'])->first();

        // پیام عمدی مبهم است تا معلوم نشود ایمیل وجود دارد یا حساب غیرفعال است
        if (! $user || ! Hash::check($data['password'], $user->password) || ! $user->is_active || $user->isSystemAccount()) {
            return response()->json([
                'success' => false,
                'error' => ['code' => 'invalid_credentials', 'message' => 'ایمیل یا رمز عبور نادرست است، یا حساب غیرفعال است.'],
            ], 401);
        }

        [$plain, $token] = UserToken::issue($user, $data['device_name'] ?? null);

        return response()->json(['success' => true, 'data' => [
            'token' => $plain,
            'token_type' => 'Bearer',
            'expires_at' => $token->expires_at->toIso8601String(),
            'user' => $this->userData($user),
        ]]);
    }

    /** GET /api/v1/app/auth/me */
    public function me(Request $request)
    {
        return response()->json(['success' => true, 'data' => $this->userData($request->user())]);
    }

    /** POST /api/v1/app/auth/logout ← فقط توکن همین دستگاه باطل می‌شود */
    public function logout(Request $request)
    {
        $request->attributes->get('user_token')->delete();

        return response()->json(['success' => true, 'data' => ['logged_out' => true]]);
    }

    /**
     * POST /api/v1/app/auth/change-password
     * همان قواعد پنل. توکن‌های دستگاه‌های دیگر باطل می‌شوند و فقط توکن همین دستگاه می‌ماند.
     */
    public function changePassword(Request $request)
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', 'different:current_password', Password::min(8)],
        ], [
            'password.confirmed' => 'تکرار رمز عبور جدید با خودش یکی نیست.',
            'password.different' => 'رمز جدید باید با رمز فعلی فرق داشته باشد.',
            'password.min' => 'رمز عبور جدید باید حداقل ۸ کاراکتر باشد.',
        ]);

        // رمز فعلی را دستی مقایسه می‌کنیم، چون قانون current_password لاراول به نشست وب وابسته است
        if (! Hash::check($data['current_password'], $request->user()->password)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['current_password' => 'رمز عبور فعلی درست نیست.']);
        }

        $request->user()->update(['password' => $data['password']]);

        $current = $request->attributes->get('user_token');
        UserToken::where('user_id', $request->user()->id)->where('id', '!=', $current->id)->delete();

        return response()->json(['success' => true, 'data' => ['changed' => true]]);
    }

    private function userData(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role->name,
            'role_title' => $user->role->title,
        ];
    }
}
