<?php

namespace App\Http\Controllers;

use App\Services\BaleBot;
use Illuminate\Http\Request;
use Throwable;

/**
 * POST /api/bale/webhook/{secret}
 * بله هر پیام یا دکمه‌ای که مدیر انبار در بات بزند را به این آدرس می‌فرستد.
 * بخش {secret} فقط در .env هست؛ بدون آن جواب ۴۰۴ است (کسی نمی‌تواند خودش را جای بله جا بزند).
 */
class BaleWebhookController extends Controller
{
    public function __invoke(Request $request, string $secret, BaleBot $bot)
    {
        $expected = (string) config('services.bale.webhook_secret');

        if ($expected === '' || ! hash_equals($expected, $secret)) {
            abort(404);
        }

        try {
            $bot->handle($request->all());
        } catch (Throwable $e) {
            // خطای ما نباید باعث شود بله همان پیام را بارها دوباره بفرستد
            report($e);
        }

        return response()->json(['ok' => true]);
    }
}
