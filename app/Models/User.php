<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    // حساب داخلی سامانه: سند «فروش اینترنتی» بعد از پرداخت به نام این حساب ثبت می‌شود.
    // غیرفعال است، کسی با آن وارد نمی‌شود و از صفحه کاربران قابل تغییر نیست.
    public const SYSTEM_EMAIL = 'system@warehouse.internal';

    protected $fillable = ['name', 'email', 'password', 'role_id', 'is_active'];

    // این ستون‌ها در خروجی JSON نمی‌آیند
    protected $hidden = ['password', 'remember_token', 'bale_link_code'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'bale_link_expires_at' => 'datetime',
        ];
    }

    // هر کاربر یک نقش دارد (کلید خارجی role_id در جدول users)
    public function role()
    {
        return $this->belongsTo(Role::class);
    }

    public function isSystemAccount(): bool
    {
        return $this->email === self::SYSTEM_EMAIL;
    }

    // آیا این کاربر تنها مدیر سیستم فعال است؟ (تا سامانه بدون مدیر سیستم نماند)
    public function isLastActiveAdmin(): bool
    {
        return $this->is_active
            && $this->role->name === 'system_admin'
            && ! static::whereKeyNot($this->id)
                ->where('is_active', true)
                ->whereHas('role', fn ($q) => $q->where('name', 'system_admin'))
                ->exists();
    }
}