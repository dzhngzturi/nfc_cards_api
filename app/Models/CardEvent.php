<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CardEvent extends Model
{
    protected $fillable = [
        'card_id','event','social_key','session_id','page','device','os','browser',
        'referrer','ip','user_agent',
    ];
}
