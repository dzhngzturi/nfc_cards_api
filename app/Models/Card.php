<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Card extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'profile_id',     // ← добави това
        'uid',
        'label',
        'status',
        'last_scanned_at',
    ];

    protected $casts = [
        'last_scanned_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function profile()
    {
        return $this->belongsTo(Profile::class, 'profile_id');
    }

    public function events()
    {
        return $this->hasMany(\App\Models\CardEvent::class);
    }

    public function leads()
    {
        return $this->hasMany(\App\Models\ContactLead::class);
    }
}