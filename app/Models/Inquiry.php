<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Inquiry extends Model
{
    protected $fillable = [
        'full_name',
        'email',
        'phone',
        'business_type',
        'message',
        'source',
        'utm_source',
        'utm_medium',
        'utm_campaign',
        'referrer',
        'ip',
        'user_agent',
        'status',
    ];
}
