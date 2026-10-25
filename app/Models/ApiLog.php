<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ApiLog extends Model
{
    const UPDATED_AT = null;

    protected $fillable = [
        'api_client_id', 'direction', 'method', 'endpoint',
        'status_code', 'duration_ms', 'error_code', 'ip_address',
    ];

    public function apiClient()
    {
        return $this->belongsTo(ApiClient::class);
    }
}