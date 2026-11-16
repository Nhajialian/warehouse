<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * اگر مدیر سیستم حساب کاربری را غیرفعال کند، آن کاربر در همان درخواست بعدی
 * از سامانه خارج می‌شود؛ لازم نیست صبر کنیم تا خودش خارج شود.
 */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $user->is_active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')
                ->withErrors(['email' => __('حساب شما غیرفعال شده است. با مدیر سیستم تماس بگیرید.')]);
        }

        return $next($request);
    }
}