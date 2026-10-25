<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TransactionType extends Model
{
    protected $fillable = ['code', 'name', 'direction', 'requires_approval', 'is_active'];

    protected function casts(): array
    {
        return ['requires_approval' => 'boolean', 'is_active' => 'boolean'];
    }

    public function transactions()
    {
        return $this->hasMany(InventoryTransaction::class);
    }
}