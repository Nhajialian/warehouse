# راهنمای API سامانه مدیریت انبار

> نمونه‌ها از روی کد ساخته شده‌اند. مقدارهای داخل آن‌ها ساختگی است و ساختار پاسخ را نشان می‌دهد.

## اتصال

- آدرس پایه: `https://anbar.neginhajialian.ir/api/v1`
- هدرهای همه درخواست‌ها:

```
Authorization: Bearer TOKEN
Accept: application/json
```

- برای POST همراه بدنه: `Content-Type: application/json`
- محدودیت: ۶۰ درخواست در دقیقه.
- زمان‌ها به وقت UTC هستند (با حرف `Z`). قیمت‌ها به ریال و عدد صحیح‌اند.
- توکن را در کد سمت مرورگر یا مخزن عمومی نگذارید.
- **هشدار:** رزرو و نهایی‌سازی، موجودی همان سروری را که به آن وصل هستید واقعاً تغییر می‌دهد.

## سرویس‌ها

| روش | مسیر | کار |
|---|---|---|
| GET | `/products` | فهرست کالاها |
| GET | `/products/{sku}` | جزئیات یک کالا |
| GET | `/categories` | دسته‌بندی‌ها |
| POST | `/stock/check` | استعلام موجودی |
| POST | `/reservations` | ساخت رزرو |
| GET | `/reservations/{id}` | دیدن رزرو |
| POST | `/reservations/{id}/finalize` | نهایی‌سازی (پس از پرداخت) |
| POST | `/reservations/{id}/release` | آزادسازی (لغو سفارش) |

ورود کاربر، ثبت و تأیید سند، گردش موجودی، گزارش و مدیریت کاربران در API **وجود ندارد**.

## فهرست کالاها

`GET /products?page=1&per_page=50` (حداکثر `per_page` برابر ۱۰۰)

- بدون `updated_since` فقط کالاهای فعال برمی‌گردند.
- با `?updated_since=2026-11-01T00:00:00Z` همه کالاهای تغییرکرده برمی‌گردند، حتی غیرفعال‌ها.

```json
{
  "success": true,
  "data": [
    {
      "sku": "SAMPLE-001",
      "name": "کالای نمونه",
      "brand": "برند نمونه",
      "short_description": "توضیح کوتاه",
      "description": "توضیح کامل",
      "category": { "id": 1, "name": "دسته نمونه", "is_active": true },
      "unit": "عدد",
      "price": 500000,
      "discount_percent": 10,
      "final_price": 450000,
      "image_url": null,
      "images": [],
      "attributes": [ { "name": "حجم", "value": "۱ لیتر" } ],
      "is_active": true,
      "available_stock": 12,
      "updated_at": "2026-11-30T05:00:00Z"
    }
  ],
  "meta": { "page": 1, "per_page": 50, "total": 1, "last_page": 1 }
}
```

`GET /products/{sku}` همان ساختار را برای یک کالا در `data` برمی‌گرداند (بدون آرایه و بدون `meta`).

## دسته‌بندی‌ها

`GET /categories` (فعال و غیرفعال)

```json
{
  "success": true,
  "data": [
    { "id": 1, "name": "دسته نمونه", "description": null, "is_active": true, "updated_at": "2026-11-30T05:00:00Z" }
  ]
}
```

## استعلام موجودی

`POST /stock/check` — چیزی رزرو نمی‌کند. برای استعلام و رزرو، تعدادهای یک کالا را جمع کنید و هر SKU را در هر درخواست فقط یک بار بفرستید. تکرار استعلام در درخواست جداگانه مجاز است.

```json
{ "items": [ { "sku": "SAMPLE-001", "quantity": 2 } ] }
```

```json
{
  "success": true,
  "data": [ { "sku": "SAMPLE-001", "requested": 2, "available_stock": 12, "is_available": true } ]
}
```

کالای ناموجود، غیرفعال یا متعلق به دسته غیرفعال، `available_stock` برابر ۰ دارد.

## ساخت رزرو

`POST /reservations`

هدر اجباری: `Idempotency-Key: یک-رشته-یکتا` (حداکثر ۱۰۰ کاراکتر). اگر پاسخ نرسید، **همان** درخواست را با **همان** کلید دوباره بفرستید.

`order_id` حداکثر ۶۴ کاراکتر است و فقط حروف لاتین، عدد، `-` و `_` دارد.

```json
{ "order_id": "TEST-1001", "items": [ { "sku": "SAMPLE-001", "quantity": 2 } ] }
```

برای هر فروشگاه، اگر همان شماره سفارش رزرو فعال یا نهایی‌شده داشته باشد، کلید جدید خطای 409 با کد duplicate_order می‌دهد، حتی اگر اقلام عوض شده باشند. پس از آزادسازی یا ثبت وضعیت انقضا می‌توان با کلید جدید دوباره رزرو کرد. تکرار همان درخواست با کلید اصلی همیشه وضعیت همان رزرو را برمی‌گرداند.

پاسخ رزرو تازه کد `201` و پاسخ تکرار همان درخواست کد `200` دارد:

```json
{
  "success": true,
  "data": {
    "reservation_id": 15,
    "order_id": "TEST-1001",
    "status": "active",
    "expires_at": "2026-11-30T05:30:00Z",
    "finalized_at": null,
    "released_at": null,
    "document_number": null,
    "items": [ { "sku": "SAMPLE-001", "quantity": 2 } ]
  }
}
```

- رزرو **همه یا هیچ** است و ۳۰ دقیقه اعتبار دارد.
- وضعیت‌ها: `active`، `finalized`، `released`، `expired`.
- `finalize` و `release` بدنه نمی‌خواهند و همین ساختار را برمی‌گردانند. پس از نهایی‌سازی، `document_number` پر می‌شود.
- هر مشتری API فقط رزروهای خودش را می‌بیند.

## اعلام غیرفعال شدن در فروشگاه

اگر کالا یا دسته را فقط در سایت خودتان غیرفعال کردید، به انبار اطلاع بدهید. این وضعیت **جدا از فعال بودن در انبار** است: موجودی، رزرو و ثبت ورود کالا تغییر نمی‌کند و فقط مدیر انبار در پنل برچسب «غیرفعال در فروشگاه» را می‌بیند.

| روش | آدرس | بدنه |
|---|---|---|
| PATCH | `/api/v1/products/{sku}/store-status` | `{"is_active": false}` |
| PATCH | `/api/v1/categories/{id}/store-status` | `{"is_active": true}` |

پاسخ موفق: `{"success": true, "data": {"sku": "DRK-001", "store_is_active": false}}` (برای دسته به‌جای sku شناسه `id` می‌آید).
خطاها: `422` (بدنه نامعتبر)، `404` (کالا یا دسته پیدا نشد)، `401` (توکن نامعتبر).

## خطاها

```json
{
  "success": false,
  "error": {
    "code": "insufficient_stock",
    "message": "موجودی قابل فروش برای برخی کالاها کافی نیست.",
    "details": [ { "sku": "SAMPLE-001", "requested": 20, "available_stock": 12 } ]
  }
}
```

| کد HTTP | `code` | معنی |
|---|---|---|
| 401 | `unauthenticated` | توکن ارسال نشده یا نامعتبر است |
| 403 | `client_inactive` | دسترسی قطع شده |
| 404 | `not_found` | کالا، رزرو یا مسیر پیدا نشد |
| 409 | `product_not_found` | کالای رزرو پیدا نشد یا غیرفعال است |
| 409 | `insufficient_stock` | موجودی کافی نیست |
| 409 | `idempotency_conflict` | کلید قبلاً برای درخواست دیگری استفاده شده |
| 409 | `invalid_status` | وضعیت یا زمان رزرو اجازه این کار را نمی‌دهد |
| 409 | `duplicate_product` | یک کالا در یک درخواست استعلام یا رزرو تکرار شده است |
| 409 | `duplicate_order` | همین فروشگاه برای این سفارش رزرو فعال یا نهایی‌شده دارد |
| 422 | `validation_error` | ورودی نامعتبر است |
| 429 | `too_many_requests` | تعداد درخواست بیش از حد است |
| 500 | `server_error` | خطای داخلی سرور |

## تست سریع

```bash
curl -H "Authorization: Bearer TOKEN" -H "Accept: application/json" \
  "https://anbar.neginhajialian.ir/api/v1/products?per_page=2"
```
