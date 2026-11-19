<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * یک پیام در صف ارسال به بله (الگوی Outbox، مثل sync_events).
 */
class BaleMessage extends Model
{
    protected $fillable = [
        'chat_id', 'text', 'reply_markup', 'status', 'attempts', 'last_error', 'next_retry_at', 'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'reply_markup' => 'array',
            'attempts' => 'integer',
            'next_retry_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }
}
