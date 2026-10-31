<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * پاسخ‌های JSON را خوانا می‌کند:
 * متن فارسی به‌صورت فارسی (نه \u0622...) و آدرس‌ها بدون \/ نوشته می‌شوند.
 * محتوای پاسخ تغییری نمی‌کند؛ فقط شکل نوشتنش.
 */
class ReadableJson
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($response instanceof JsonResponse) {
            $response->setEncodingOptions(
                $response->getEncodingOptions() | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            );
        }

        return $response;
    }
}