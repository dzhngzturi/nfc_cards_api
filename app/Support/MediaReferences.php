<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

final class MediaReferences
{
    // Include inactive and soft-deleted records, historical order snapshots,
    // and both local and externally hosted media references.
    public const COLUMNS = [
        'site_sections' => ['title', 'content', 'settings'],
        'site_settings' => ['value'],
        'categories' => ['image_url', 'description'],
        'products' => ['description'],
        'product_variants' => ['images', 'meta'],
        'order_items' => ['image_front', 'customization'],
        'profiles' => ['avatar_url', 'cover_image_url', 'website', 'jumplink_url', 'social_links', 'bio'],
    ];

    /**
     * A conservative substring check: a matching filename stem anywhere in
     * known stored content prevents deletion, even if it is only a possible
     * reference. This also handles normal relative, absolute and JSON URLs,
     * and URL-encoded filenames (which may not contain the literal stem).
     */
    public static function mayReference(string $path): bool
    {
        $stem = pathinfo($path, PATHINFO_FILENAME);

        if ($stem === '') {
            return true;
        }

        // Check profiles first; the most common shared-image case is cheap.
        $sources = ['profiles' => self::COLUMNS['profiles']] + self::COLUMNS;

        foreach ($sources as $table => $columns) {
            if (DB::table($table)->where(function ($query) use ($columns, $stem) {
                foreach ($columns as $column) {
                    $query->orWhere($column, 'like', '%' . $stem . '%');
                }
            })->exists()) {
                return true;
            }

            // Only inspect possible encoded URLs when the direct check misses.
            // Use an explicit LIKE escape so MariaDB and SQLite agree.
            $encodedReference = false;
            DB::table($table)
                ->select(['id', ...$columns])
                ->where(function ($query) use ($columns) {
                    foreach ($columns as $column) {
                        $wrapped = $query->getGrammar()->wrap($column);
                        $query->orWhereRaw("$wrapped LIKE ? ESCAPE '!'", ['%!%%']);
                    }
                })
                ->chunkById(100, function ($rows) use ($columns, $stem, &$encodedReference) {
                    foreach ($rows as $row) {
                        foreach ($columns as $column) {
                            $value = $row->{$column};

                            if (is_string($value) && stripos(rawurldecode($value), $stem) !== false) {
                                $encodedReference = true;

                                return false;
                            }
                        }
                    }

                    return true;
                });

            if ($encodedReference) {
                return true;
            }
        }

        return false;
    }
}
