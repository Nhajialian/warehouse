<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * خطای عملیات انبار (مثلاً موجودی ناکافی یا تأیید دوباره سند).
 * errorCode یک کد ثابت انگلیسی است که در پاسخ JSON به فروشگاه هم برمی‌گردد.
 * details اطلاعات تکمیلی است؛ مثلاً فهرست کالاهایی که موجودی‌شان کافی نیست.
 */
class StockOperationException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly array $details = [],
    ) {
        parent::__construct($message);
    }
}