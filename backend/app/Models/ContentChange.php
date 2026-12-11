<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ContentChange extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['payload' => 'array', 'before' => 'array', 'reviewed_at' => 'datetime'];

    public const OPEN = ['pending', 'returned'];

    public function scopeOpen($query)
    {
        return $query->whereIn('status', self::OPEN);
    }
}
