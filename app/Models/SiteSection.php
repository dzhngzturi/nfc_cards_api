<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class SiteSection extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'page_key',
        'key',
        'title',
        'type',
        'content',
        'settings',
        'position',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'content' => 'array',
            'settings' => 'array',
            'position' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
