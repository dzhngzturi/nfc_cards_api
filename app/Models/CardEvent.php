<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CardEvent extends Model
{
    protected $fillable = [
        'card_id',
        'profile_id',
        'event',
        'social_key',
        'session_id',
        'page',
        'device',
        'os',
        'browser',
        'referrer',
        'ip',
        'user_agent',
    ];

    public function card()
    {
        return $this->belongsTo(Card::class);
    }

    public function profile()
    {
        return $this->belongsTo(Profile::class);
    }
}
