<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Role extends Model
{
    // ظاهر هر نقش در پنل (آیکون، رنگ کارت، رنگ برچسب) و شرح دسترسی‌اش
    public const UI = [
        'system_admin' => [
            'icon' => 'bi-shield-lock', 'tone' => 'tone-primary', 'badge' => 'badge-primary-soft',
            'desc' => 'مدیریت کاربران و نقش‌ها، بازنشانی رمز و سامانه‌های متصل. به عملیات انبار دسترسی ندارد.',
        ],
        'warehouse_manager' => [
            'icon' => 'bi-person-badge', 'tone' => 'tone-info', 'badge' => 'badge-info-soft',
            'desc' => 'همه کارهای اپراتور، به‌علاوه تعریف کالا و دسته، تأیید یا رد اسناد، نظارت بر رزروها و گزارش‌ها. سند خودش بدون نیاز به تأیید اعمال می‌شود.',
        ],
        'warehouse_operator' => [
            'icon' => 'bi-person-workspace', 'tone' => 'tone-success', 'badge' => 'badge-success-soft',
            'desc' => 'ثبت ورود و خروج کالا، شمارش موجودی و مشاهده کالاها و گردش. سندهایش تا تأیید مدیر انبار روی موجودی اعمال نمی‌شوند.',
        ],
    ];

    // ظاهر همین نقش؛ اگر نقش تازه‌ای اضافه شود، ظاهر پیش‌فرض می‌گیرد
    public function ui(): array
    {
        return self::UI[$this->name] ?? ['icon' => 'bi-person', 'tone' => 'tone-primary', 'badge' => 'badge-muted-soft', 'desc' => ''];
    }

    protected $fillable = ['name', 'title', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    // هر نقش چند کاربر دارد
    public function users()
    {
        return $this->hasMany(User::class);
    }
}