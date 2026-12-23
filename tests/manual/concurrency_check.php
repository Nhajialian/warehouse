<?php

/**
 * آزمون دستی هم‌زمانی رزرو. فقط روی نسخه محلی (لپ‌تاپ) اجرا شود.
 * وب‌سرور باید چند درخواست را با هم پردازش کند (Apache یا Nginx در Laragon)؛
 * php artisan serve روی ویندوز درخواست‌ها را پشت سر هم اجرا می‌کند و این آزمون را بی‌معنی می‌کند.
 *
 * برای اجرای هر سه سناریو کالایی با دست‌کم ۱۰ واحد قابل فروش انتخاب شود.
 * اجرا:  php tests/manual/concurrency_check.php http://warehouse.test API_TOKEN SKU
 *
 * توجه: روی دیتابیس محلی رزرو می‌سازد (در پایان آزاد می‌کند) و ممکن است هشدار «تقاضای ازدست‌رفته» ثبت شود.
 */

if ($argc < 4) {
    exit("usage: php concurrency_check.php BASE_URL TOKEN SKU\n");
}

[, $base, $token, $sku] = $argv;
$base = rtrim($base, '/');
$host = (string) parse_url($base, PHP_URL_HOST);

if (! in_array($host, ['localhost', '127.0.0.1'], true) && ! str_ends_with($host, '.test')) {
    exit("فقط روی localhost یا دامنه .test اجرا می‌شود.\n");
}

const PARALLEL = 10;

function handle(string $method, string $url, string $token, ?array $body = null, ?string $key = null): CurlHandle
{
    $headers = ["Authorization: Bearer {$token}", 'Accept: application/json', 'Content-Type: application/json'];
    if ($key) {
        $headers[] = "Idempotency-Key: {$key}";
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 60,
    ]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    }

    return $ch;
}

function call(string $method, string $url, string $token): array
{
    $ch = handle($method, $url, $token);
    $raw = curl_exec($ch);

    return [curl_getinfo($ch, CURLINFO_RESPONSE_CODE), json_decode((string) $raw, true)];
}

function available(string $base, string $token, string $sku): int
{
    [$code, $json] = call('GET', "{$base}/api/v1/products/{$sku}", $token);
    if ($code !== 200) {
        exit("خواندن کالا ناموفق بود (HTTP {$code})\n");
    }

    return $json['data']['available_stock'];
}

function scenario(string $title, string $base, string $token, string $sku, bool $sameKey, array $expected, bool $oneOrder = false): bool
{
    $stock = available($base, $token, $sku);
    if ($stock < 1) {
        exit("این کالا موجودی قابل فروش ندارد.\n");
    }

    if ($oneOrder && $stock < PARALLEL) {
        echo "[SKIP] {$title}: stock must be at least ".PARALLEL."\n";

        return false;
    }
    $quantity = $oneOrder ? 1 : $stock;
    $run = bin2hex(random_bytes(4));
    $multi = curl_multi_init();
    $handles = [];
    for ($i = 0; $i < PARALLEL; $i++) {
        $suffix = $sameKey ? 'same' : $i;
        // در سناریوی سوم فقط کلیدها متفاوت‌اند و برای هر ده درخواست موجودی کافی است.
        $order = $oneOrder ? 'order' : $suffix;
        $handles[$i] = handle('POST', "{$base}/api/v1/reservations", $token,
            ['order_id' => "CC-{$run}-{$order}", 'items' => [['sku' => $sku, 'quantity' => $quantity]]],
            "cc-{$run}-{$suffix}");
        curl_multi_add_handle($multi, $handles[$i]);
    }
    do {
        curl_multi_exec($multi, $running);
        curl_multi_select($multi);
    } while ($running);

    $codes = [];
    $ids = [];
    $conflicts = 0;
    $responsesWithId = 0;
    foreach ($handles as $ch) {
        $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $codes[$code] = ($codes[$code] ?? 0) + 1;
        $json = json_decode((string) curl_multi_getcontent($ch), true);
        $id = $json['data']['reservation_id'] ?? null;
        $expectedError = $oneOrder ? 'duplicate_order' : 'insufficient_stock';
        if ($code === 409 && ($json['error']['code'] ?? null) === $expectedError) {
            $conflicts++;
        }
        if ($id) {
            $ids[$id] = true;
            $responsesWithId++;
        }
    }
    ksort($codes);
    ksort($expected);

    $left = available($base, $token, $sku);
    $ok = $codes === $expected && count($ids) === 1 && $left === $stock - $quantity
        && $responsesWithId === ($sameKey ? PARALLEL : 1)
        && $conflicts === ($expected[409] ?? 0);

    foreach (array_keys($ids) as $id) {
        [$code] = call('POST', "{$base}/api/v1/reservations/{$id}/release", $token);
        $ok = $ok && $code === 200;
    }

    $restored = available($base, $token, $sku);
    $ok = $ok && $restored === $stock;
    echo ($ok ? '[PASS] ' : '[FAIL] ')."{$title}\n";
    echo "  stock={$stock} codes=".json_encode($codes).' reservations='.count($ids)." available_after={$left} restored={$restored}\n";

    return $ok;
}

$a = scenario('10 different orders for the whole stock: exactly one wins', $base, $token, $sku, false, [201 => 1, 409 => PARALLEL - 1]);
$b = scenario('10 copies of the same request: one 201, the rest 200', $base, $token, $sku, true, [200 => PARALLEL - 1, 201 => 1]);

$c = scenario('10 keys for one order: one 201, nine duplicate_order errors', $base, $token, $sku, false, [201 => 1, 409 => PARALLEL - 1], true);

exit($a && $b && $c ? 0 : 1);
