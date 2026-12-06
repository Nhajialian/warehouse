<?php

namespace App\Http\Middleware;

use App\Models\UserToken;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * بررسی توکن شخصی کاربر (اپ).
 * اپ باید هدر Authorization: Bearer <token> بفرستد؛ ما فقط هش SHA-256 توکن را با جدول user_tokens مقایسه می‌کنیم.
 * کاربر شناسایی‌شده در درخواست قرار می‌گیرد تا همه کدهای موجود (نقش، سند و ...) مثل پنل کار کنند.
 */
class AuthenticateUserToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $plain = $request->bearerToken();

        if (! $plain) {
            return $this->error('unauthenticated', 'توکن ارسال نشده است.', 401);
        }

        $token = UserToken::with('user.role')
            ->where('token_hash', hash('sha256', $plain))
            ->where('expires_at', '>', now())
            ->first();

        if (! $token) {
            return $this->error('unauthenticated', 'توکن نامعتبر یا منقضی است. دوباره وارد شوید.', 401);
        }

        $user = $token->user;

        if (! $user->is_active || $user->isSystemAccount()) {
            return $this->error('user_inactive', 'حساب کاربری غیرفعال است.', 403);
        }

        Auth::setUser($user);
        $request->setUserResolver(fn () => $user);
        $request->attributes->set('user_token', $token);

        // زمان آخرین استفاده (بدون تغییر updated_at)
        $token->forceFill(['last_used_at' => now()])->saveQuietly();

        return $next($request);
    }

    private function error(string $code, string $message, int $status): Response
    {
        return response()->json([
            'success' => false,
            'error' => ['code' => $code, 'message' => $message],
        ], $status);
    }
}
