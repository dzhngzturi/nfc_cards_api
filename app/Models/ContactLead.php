<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ContactLead extends Model
{
    protected $fillable = [
        'card_id',
        'profile_id',
        'name',
        'phone',
        'email',
        'message',
        'source',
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
