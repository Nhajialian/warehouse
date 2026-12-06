<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * توکن شخصی یک کاربر برای ورود از راه API (اپ).
 */
class UserToken extends Model
{
    public const LIFETIME_DAYS = 30;   // مدت اعتبار هر توکن
    public const MAX_PER_USER = 5;     // حداکثر دستگاه هم‌زمان برای هر کاربر

    protected $fillable = ['user_id', 'name', 'token_hash', 'last_used_at', 'expires_at'];

    protected function casts(): array
    {
        return ['last_used_at' => 'datetime', 'expires_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * توکن تازه می‌سازد. مقدار خام فقط همین یک بار برگردانده می‌شود.
     * توکن‌های منقضی و توکن‌های قدیمی‌تر از سقف دستگاه‌ها پاک می‌شوند.
     *
     * @return array{0: string, 1: self}
     */
    public static function issue(User $user, ?string $name = null): array
    {
        static::where('user_id', $user->id)->where('expires_at', '<=', now())->delete();

        $keep = static::MAX_PER_USER - 1;
        $old = static::where('user_id', $user->id)->latest('id')->skip($keep)->take(100)->pluck('id');
        static::whereIn('id', $old)->delete();

        $plain = Str::random(60);
        $token = static::create([
            'user_id' => $user->id,
            'name' => $name !== null ? Str::limit($name, 100, '') : null,
            'token_hash' => hash('sha256', $plain),
            'expires_at' => now()->addDays(static::LIFETIME_DAYS),
        ]);

        return [$plain, $token];
    }
}
