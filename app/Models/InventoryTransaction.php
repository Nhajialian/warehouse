<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InventoryTransaction extends Model
{
    public const APPROVAL_AUTOMATIC = 'automatic';
    public const APPROVAL_MANUAL = 'manual';

    protected $fillable = [
        'document_number', 'document_date', 'transaction_type_id', 'status', 'source',
        'counterparty', 'reservation_id', 'created_by', 'approved_by', 'approved_at', 'approval_mode', 'notes',
    ];

    protected function casts(): array
    {
        return ['document_date' => 'date', 'approved_at' => 'datetime'];
    }

    public function type()
    {
        return $this->belongsTo(TransactionType::class, 'transaction_type_id');
    }

    public function items()
    {
        return $this->hasMany(InventoryTransactionItem::class);
    }

    public function reservation()
    {
        return $this->belongsTo(StockReservation::class, 'reservation_id');
    }

    // ستون FK اینجا created_by است، پس اسمش را صریح می‌دهیم
    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
