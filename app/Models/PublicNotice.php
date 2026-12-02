<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PublicNotice extends Model
{
    protected $fillable = ['admin_id', 'title', 'body', 'is_active', 'starts_at', 'ends_at'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }
}
