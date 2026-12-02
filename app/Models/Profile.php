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
        'avatar_position',
        'cover_image_url',
        'cover_position',
        'bio',
        'phone',
        'email',
        'website',
        'social_links',
        'mode',          // standard | exchange | connect | jumplink
        'jumplink_url',
        'is_public',
        'slug',
    ];

    protected $casts = [
        'social_links' => 'array',
        'is_public'    => 'boolean',
        'avatar_position' => 'float',
        'cover_position'  => 'float',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function cards()
    {
        return $this->hasMany(Card::class, 'profile_id');
    }

    public function subscriptions()
    {
        return $this->hasMany(Subscription::class, 'profile_id');
    }
}
