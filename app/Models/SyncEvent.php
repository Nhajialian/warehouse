<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SyncEvent extends Model
{
    protected $fillable = [
        'api_client_id', 'event_type', 'product_id', 'payload', 'status',
        'attempts', 'last_error', 'next_retry_at', 'sent_at',
    ];

    protected function casts(): array
    {
        return ['payload' => 'array', 'next_retry_at' => 'datetime', 'sent_at' => 'datetime'];
    }

    public function apiClient()
    {
        return $this->belongsTo(ApiClient::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}