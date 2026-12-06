<?php

use App\Exceptions\StockOperationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => \App\Http\Middleware\EnsureUserHasRole::class,
            'active' => \App\Http\Middleware\EnsureUserIsActive::class,
            'api.client' => \App\Http\Middleware\AuthenticateApiClient::class,
            'api.log' => \App\Http\Middleware\LogApiRequest::class,
             'api.json' => \App\Http\Middleware\ReadableJson::class,
            'api.user' => \App\Http\Middleware\AuthenticateUserToken::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // همه خطاهای مسیرهای api/* با یک قالب ثابت برگردانده می‌شوند:
        // { "success": false, "error": { "code": "...", "message": "...", "details": ... } }
        $apiError = fn (string $code, string $message, int $status, $details = null) => response()->json([
            'success' => false,
            'error' => array_filter(
                ['code' => $code, 'message' => $message, 'details' => $details],
                fn ($v) => $v !== null
            ),
        ], $status);

        $exceptions->render(function (ValidationException $e, Request $request) use ($apiError) {
            if ($request->is('api/*')) {
                return $apiError('validation_error', 'داده‌های ورودی نامعتبر است.', 422, $e->errors());
            }
        });

        $exceptions->render(function (StockOperationException $e, Request $request) use ($apiError) {
            if ($request->is('api/*')) {
                return $apiError($e->errorCode, $e->getMessage(), 409, $e->details ?: null);            
                }
        });

        $exceptions->render(function (ThrottleRequestsException $e, Request $request) use ($apiError) {
            if ($request->is('api/*')) {
                return $apiError('too_many_requests', 'تعداد درخواست‌ها بیش از حد مجاز است.', 429);
            }
        });

        // abort(403, ...) یک HttpException با کد ۴۰۳ می‌سازد؛ فقط همین را به قالب ثابت API تبدیل می‌کنیم
        $exceptions->render(function (HttpExceptionInterface $e, Request $request) use ($apiError) {
            if ($request->is('api/*') && $e->getStatusCode() === 403) {
                return $apiError('forbidden', $e->getMessage() ?: 'شما به این بخش دسترسی ندارید.', 403);
            }
        });

        $exceptions->render(function (NotFoundHttpException $e, Request $request) use ($apiError) {
            if ($request->is('api/*')) {
                return $apiError('not_found', 'مورد درخواستی پیدا نشد.', 404);
            }
        });

        $exceptions->render(function (Throwable $e, Request $request) use ($apiError) {
            if ($request->is('api/*') && ! $e instanceof HttpExceptionInterface && ! $e instanceof AuthenticationException) {
                report($e);   // جزئیات خطا فقط در لاگ سرور ثبت می‌شود و به فروشگاه نشان داده نمی‌شود

                return $apiError('server_error', 'خطای داخلی سامانه.', 500);
            }
        });
    })->create();