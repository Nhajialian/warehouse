<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Role extends Model
{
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