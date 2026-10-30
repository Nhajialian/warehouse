<?php

namespace App\Http\Middleware;

use App\Models\ApiLog;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * ثبت هر درخواست ورودی API در جدول api_logs:
 * روش، مسیر، کد پاسخ، مدت زمان، کد خطا، IP و فروشگاه درخواست‌دهنده.
 * محتوای درخواست و توکن ذخیره نمی‌شود (اطلاعات حساس).
 */
class LogApiRequest
{
    public function handle(Request $request, Closure $next): Response
    {
        $start = microtime(true);

        $response = $next($request);

        try {
            $errorCode = null;
            if ($response->getStatusCode() >= 400) {
                $errorCode = json_decode($response->getContent(), true)['error']['code'] ?? null;
            }

            ApiLog::create([
                'api_client_id' => $request->attributes->get('api_client')?->id,
                'direction' => 'inbound',
                'method' => $request->method(),
                'endpoint' => '/'.$request->path(),
                'status_code' => $response->getStatusCode(),
                'duration_ms' => (int) round((microtime(true) - $start) * 1000),
                'error_code' => $errorCode,
                'ip_address' => $request->ip(),
            ]);
        } catch (Throwable $e) {
            report($e);   // اگر ثبت لاگ خطا داد، پاسخ اصلی نباید خراب شود
        }

        return $response;
    }
}