<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Profile extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'full_name',
        'job_title',
        'company',
        'avatar_url',
        'cover_image_url',
        'bio',
        'phone',
        'email',
        'website',
        'social_links',
        'mode',
        'jumplink_url',
        'slug',
        'is_public',
    ];

    protected $casts = [
        'social_links' => 'array',
        'is_public'    => 'boolean',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function cards()
    {
        return $this->hasMany(Card::class);
    }

}
