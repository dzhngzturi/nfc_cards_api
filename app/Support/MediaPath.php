<?php

namespace App\Support;

final class MediaPath
{
    /** Convert a trusted public-disk storage key to a host-independent public path. */
    public static function publicPath(string $path): string
    {
        return '/storage/' . ltrim($path, '/');
    }
}
