<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Announcement extends Model
{
    protected $fillable = [
        'slug',
        'title',
        'summary',
        'body',
        'category',
        'image',
        'file_url',
        'file_name',
        'published_at',
        'pinned_until',
        'is_published',
        'translations',
    ];

    protected $casts = [
        'translations' => 'array',
        'is_published' => 'boolean',
        'published_at' => 'date',
        'pinned_until' => 'date',
    ];
}
