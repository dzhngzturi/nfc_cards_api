<?php

namespace App\Services\Profile;

enum ProfileMediaType: string
{
    case Avatar = 'avatar';
    case Cover = 'cover';

    public function folder(): string
    {
        return match ($this) {
            self::Avatar => 'avatars',
            self::Cover => 'covers',
        };
    }

    public function pathAttribute(): string
    {
        return match ($this) {
            self::Avatar => 'avatar_url',
            self::Cover => 'cover_image_url',
        };
    }

    public function positionAttribute(): string
    {
        return $this->value . '_position';
    }
}
