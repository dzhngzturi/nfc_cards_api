<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Support\Str;
use App\Models\Profile;
use App\Support\AdminPermissions;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;
    protected $attributes = [
        'is_active' => true,
    ];

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
    ];


    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role'     => 'string',
            'permissions' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function isAdmin(): bool
    {
        return in_array($this->role, ['admin', 'super_admin'], true);
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === 'super_admin';
    }

    public function hasPermission(string $permission): bool
    {
        if (! in_array($permission, AdminPermissions::ALL, true)) {
            return false;
        }

        return $this->isSuperAdmin() || ($this->role === 'admin'
            && in_array($permission, $this->permissions ?? [], true));
    }

    // RELATIONS
    public function profile()
    {
        return $this->hasOne(Profile::class, 'user_id');
    }

    protected static function booted()
    {
        static::created(function (User $user) {
            if (! $user->profile) {
                $user->profile()->create([
                    'full_name' => $user->name ?? 'New User',
                    'slug'      => Str::slug($user->name ?: 'user') . '-' . $user->id,
                ]);
            }
        });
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
