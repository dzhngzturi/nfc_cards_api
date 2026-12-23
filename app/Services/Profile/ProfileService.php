<?php

namespace App\Services\Profile;

use App\Models\Profile;
use App\Models\User;
use Illuminate\Support\Str;

class ProfileService
{
    public const DEFAULT_POSITION = 50;

    public function ensure(User $user): Profile
    {
        $name = $user->name ?: 'New User';

        return Profile::firstOrCreate(
            ['user_id' => $user->id],
            [
                'full_name' => $name,
                'slug' => $this->slug($user, $name),
                'avatar_position' => self::DEFAULT_POSITION,
                'cover_position' => self::DEFAULT_POSITION,
                'mode' => 'standard',
                'is_public' => true,
            ]
        );
    }

    public function update(User $user, array $data): Profile
    {
        $profile = $this->ensure($user);

        foreach (['avatar_position', 'cover_position'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = self::position($data[$field]);
            }
        }

        if (! $profile->slug && ! empty($data['full_name'])) {
            $profile->slug = $this->slug($user, $data['full_name']);
        }

        if (isset($data['mode']) && $data['mode'] !== 'jumplink') {
            $data['jumplink_url'] = null;
        }

        // Only validated profile fields are supplied by the controller.
        $profile->fill($data);
        $profile->save();

        return $profile;
    }

    public static function position(mixed $value): int
    {
        // The database stores integer percentages. A null means centered.
        return $value === null
            ? self::DEFAULT_POSITION
            : (int) round(max(0, min(100, (float) $value)));
    }

    private function slug(User $user, string $name): string
    {
        $suffix = '-' . $user->id;
        $base = Str::slug($name);

        // Reserve room for the ID in the existing VARCHAR(255) column.
        $base = rtrim(substr($base, 0, 255 - strlen($suffix)), '-');

        return ($base !== '' ? $base : 'user') . $suffix;
    }
}
