<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ApiClient extends Model
{
    protected $fillable = ['name', 'token_hash', 'webhook_url', 'webhook_token', 'is_active', 'last_used_at'];

    // این دو ستون هرگز در خروجی JSON نمی‌آیند
    protected $hidden = ['token_hash', 'webhook_token'];

    protected function casts(): array
    {
        return [
            'webhook_token' => 'encrypted',   // خودکار رمزنگاری/رمزگشایی می‌شود
            'is_active' => 'boolean',
            'last_used_at' => 'datetime',
        ];
    }

    public function reservations()
    {
        return $this->hasMany(StockReservation::class);
    }

    public function logs()
    {
        return $this->hasMany(ApiLog::class);
    }

    public function syncEvents()
    {
        return $this->hasMany(SyncEvent::class);
    }
}