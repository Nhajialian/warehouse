<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class ProductThumbnail
{
    private const SIZE = 300;

    public static function path(string $original): string
    {
        return 'products/thumbnails/'.hash('sha256', $original).'.jpg';
    }

    // خواندن فهرست نباید باعث ساخت تصویر یا درخواست به سایت دیگری شود.
    public function urlFor(Product $product): ?string
    {
        $disk = Storage::disk('public');

        foreach ($product->images as $image) {
            $path = $image->path;
            if (Str::startsWith($path, ['https://', 'http://']) && filter_var($path, FILTER_VALIDATE_URL)) {
                return $path;
            }

            if (! $this->isLocalImage($path) || ! $disk->fileExists($path)) {
                continue;
            }

            $thumbnail = self::path($path);
            $file = $this->isCurrent($disk, $path, $thumbnail) ? $thumbnail : $path;

            return url($disk->url(str_replace('%2F', '/', rawurlencode($file))));
        }

        return null;
    }

    private function isCurrent(FilesystemAdapter $disk, string $path, string $thumbnail): bool
    {
        return $disk->fileExists($thumbnail) && $disk->lastModified($thumbnail) >= $disk->lastModified($path);
    }

    private function isLocalImage(string $path): bool
    {
        return str_starts_with($path, 'products/')
            && ! Str::contains($path, ['../', '\\', "\0"]);
    }

    // فقط پس از ثبت موفق تصویر یا با فرمان آماده‌سازی تصاویر قبلی اجرا می‌شود.
    public function generate(string $path): bool
    {
        if (! $this->isLocalImage($path) || ! function_exists('imagejpeg')) {
            return false;
        }

        $disk = Storage::disk('public');
        $thumbnail = self::path($path);

        try {
            if (! $disk->fileExists($path)) {
                return false;
            }
            if ($this->isCurrent($disk, $path, $thumbnail)) {
                return true;
            }

            $source = $disk->path($path);
            $info = @getimagesize($source);
            if (! $info || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
                return false;
            }

            [$width, $height] = $info;
            $longest = max($width, $height);
            // عکس کوچک را بزرگ نکن و قبل از باز کردن فایل، مصرف حافظه را محدود کن.
            $pixels = $width * $height;
            $limit = ini_parse_quantity(ini_get('memory_limit'));
            if ($longest <= self::SIZE || $pixels > 16000000
                || ($limit > 0 && memory_get_usage(true) + $pixels * 6 + 8388608 > $limit)) {
                return false;
            }

            $original = match ($info[2]) {
                IMAGETYPE_JPEG => @imagecreatefromjpeg($source),
                IMAGETYPE_PNG => @imagecreatefrompng($source),
                IMAGETYPE_WEBP => @imagecreatefromwebp($source),
            };
            if (! $original) {
                return false;
            }

            $w = max(1, (int) round($width * self::SIZE / $longest));
            $h = max(1, (int) round($height * self::SIZE / $longest));
            $preview = imagecreatetruecolor($w, $h);
            imagefill($preview, 0, 0, imagecolorallocate($preview, 255, 255, 255));
            if (! imagecopyresampled($preview, $original, 0, 0, 0, 0, $w, $h, $width, $height)) {
                return false;
            }

            // تا زمان تکمیل فایل، نشانی عکس اصلی اعتبار دارد.
            $directory = dirname($thumbnail);
            if (! $disk->directoryExists($directory)) {
                $disk->makeDirectory($directory);
                $disk->setVisibility($directory, 'public');
            }
            $target = $disk->path($thumbnail);
            $temp = $target.'.'.Str::random(12).'.tmp';

            return imagejpeg($preview, $temp, 82) && filesize($temp) > 0
                && chmod($temp, 0644) && rename($temp, $target);
        } catch (Throwable $e) {
            report($e);

            return false;
        } finally {
            if (isset($temp) && is_file($temp)) {
                @unlink($temp);
            }
        }
    }
}
