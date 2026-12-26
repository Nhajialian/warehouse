<?php

namespace App\Console\Commands;

use App\Models\ProductImage;
use App\Services\ProductThumbnail;
use Illuminate\Console\Command;

class MakeProductThumbnails extends Command
{
    protected $signature = 'products:thumbnails';

    protected $description = 'آماده‌سازی تصویر کوچک کالاهای قبلی برای فهرست اپ انبار';

    public function handle(ProductThumbnail $thumbnails): int
    {
        if (! function_exists('imagejpeg')) {
            $this->warn('GD JPEG unavailable. The app will use original images.');

            return self::SUCCESS;
        }

        $ready = $skipped = 0;
        foreach (ProductImage::query()->select(['id', 'path'])->lazyById(100) as $image) {
            if ($thumbnails->generate($image->path)) {
                $ready++;
            } else {
                $skipped++;
            }
        }
        $this->info("Thumbnails ready: $ready | Skipped: $skipped");

        return self::SUCCESS;
    }
}
