<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens; // <-- ВАЖНО

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable; // <-- добавяме HasApiTokens

    protected $fillable = [
        'name',
        'email',
        'password',
        'is_admin', // ако ползваме admin
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password'         => 'hashed',   // Laravel 11/12 стил – хешва автоматично
            'is_admin'         => 'boolean',
        ];
    }

    // RELATIONS

    public function profile()
    {
        return $this->hasOne(Profile::class);
    }

    public function cards()
    {
        return $this->hasMany(Card::class);
    }

    public function orders()
    {
        return $this->hasMany(Order::class);
    }
}
