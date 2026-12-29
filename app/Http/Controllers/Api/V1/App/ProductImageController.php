<?php

namespace App\Http\Controllers\Api\V1\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\AppProductImageRequest;
use App\Http\Requests\ProductRequest;
use App\Models\Product;
use App\Services\ProductThumbnail;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class ProductImageController extends Controller
{
    public function __invoke(AppProductImageRequest $request, ProductThumbnail $thumbnails, string $sku): JsonResponse
    {
        $file = $request->file('image');
        $disk = Storage::disk('public');
        $name = $file->hashName();
        $path = 'products/'.$name;
        $writeStarted = false;

        try {
            $product = DB::transaction(function () use ($sku, $file, $disk, $name, $path, &$writeStarted): Product {
                // درخواست‌های هم‌زمان برای یک کالا باید نوبتی ظرفیت گالری را بررسی کنند.
                $product = Product::where('sku', $sku)->lockForUpdate()->firstOrFail();
                $images = $product->images()->lockForUpdate()->get();
                if ($images->count() >= ProductRequest::MAX_IMAGES) {
                    throw ValidationException::withMessages([
                        'image' => __('هر کالا حداکثر :max تصویر می‌تواند داشته باشد.', ['max' => ProductRequest::MAX_IMAGES]),
                    ]);
                }

                if ($disk->exists($path)) {
                    throw new RuntimeException('Product image path already exists.');
                }

                $writeStarted = true;
                if (! $disk->putFileAs('products', $file, $name, 'public')) {
                    throw new RuntimeException('Could not store product image.');
                }

                // ترتیب قبلی حفظ می‌شود. فقط ذخیره عکس اصلی رویداد همگام‌سازی می‌سازد.
                foreach ($images as $index => $image) {
                    $image->updateQuietly(['sort_order' => $index + 2]);
                }

                $product->images()->create(['path' => $path, 'sort_order' => 1]);

                return $product->load('images');
            });
        } catch (Throwable $e) {
            // لغو تراکنش پایگاه داده فایل روی دیسک را پاک نمی‌کند.
            if ($writeStarted) {
                $disk->delete($path);
            }
            throw $e;
        }

        $thumbnails->generate($path);

        return response()->json([
            'success' => true,
            'data' => [
                'sku' => $product->sku,
                'image_url' => $thumbnails->urlFor($product),
            ],
        ], 201);
    }
}
