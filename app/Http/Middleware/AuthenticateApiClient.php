<?php

namespace App\Http\Middleware;

use App\Models\ApiClient;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * بررسی توکن فروشگاه.
 * فروشگاه باید هدر Authorization: Bearer <token> بفرستد.
 * ما هش SHA-256 توکن را با ستون token_hash مقایسه می‌کنیم (خود توکن هیچ‌جا ذخیره نشده).
 */
class AuthenticateApiClient
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();

        if (! $token) {
            return $this->error('unauthenticated', 'توکن ارسال نشده است.', 401);
        }

        $client = ApiClient::where('token_hash', hash('sha256', $token))->first();

        if (! $client) {
            return $this->error('unauthenticated', 'توکن نامعتبر است.', 401);
        }

        if (! $client->is_active) {
            return $this->error('client_inactive', 'دسترسی این مشتری API غیرفعال شده است.', 403);
        }

        // مشتری شناسایی‌شده را در درخواست نگه می‌داریم تا Controller و لاگ از آن استفاده کنند
        $request->attributes->set('api_client', $client);

        // زمان آخرین استفاده (بدون تغییر updated_at)
        $client->forceFill(['last_used_at' => now()])->saveQuietly();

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