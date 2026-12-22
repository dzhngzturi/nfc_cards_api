<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class AuditSiteMedia extends Command
{
    protected $signature = 'media:audit-site-media
        {--delete= : Delete one reviewed candidate while in maintenance mode}';

    protected $description = 'Find old, potentially unused CMS media without deleting files by default';

    private const MINIMUM_AGE_DAYS = 30;

    private const UUID_PATTERN = '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}';

    // Query the raw tables to include inactive and soft-deleted records.
    private const REFERENCE_COLUMNS = [
        'site_sections' => ['title', 'content', 'settings'],
        'site_settings' => ['value'],
        'categories' => ['image_url', 'description'],
        'products' => ['description'],
        'product_variants' => ['images', 'meta'],
        'order_items' => ['image_front', 'customization'],
        'profiles' => ['avatar_url', 'cover_image_url', 'website', 'jumplink_url', 'social_links', 'bio'],
    ];

    public function handle(): int
    {
        $delete = $this->option('delete');

        if ($delete !== null && ! app()->isDownForMaintenance()) {
            $this->error('Deletion requires maintenance mode.');

            return self::FAILURE;
        }

        $disk = Storage::disk('public');
        $cutoff = now()->subDays(self::MINIMUM_AGE_DAYS)->timestamp;
        $candidates = [];

        // Only inspect generated filenames directly inside the CMS folders.
        // Leave manually named and unrelated files untouched.
        foreach (
            [
                'site-media/images' => 'webp|jpg|jpeg|png',
                'site-media/videos' => 'mp4|webm',
            ] as $folder => $extensions
        ) {
            $pattern = '~\A' . $folder . '/(' . self::UUID_PATTERN
                . ')\.(?:' . $extensions . ')\z~i';

            foreach ($disk->files($folder) as $path) {
                if (preg_match($pattern, $path, $match) !== 1) {
                    continue;
                }

                if ($disk->lastModified($path) > $cutoff) {
                    continue;
                }

                $candidates[$path] = strtolower($match[1]);
            }
        }

        // Match UUIDs conservatively, regardless of relative/absolute URLs,
        // nested JSON, encoded URLs, HTML or query strings.
        $referenced = $this->referencedIds(array_values($candidates));

        $unused = array_filter(
            $candidates,
            fn(string $id): bool => ! isset($referenced[$id])
        );

        ksort($unused);

        if ($delete !== null) {
            if (! is_string($delete) || ! isset($unused[$delete])) {
                $this->error('The selected file is not an eligible unused CMS media candidate.');

                return self::FAILURE;
            }

            // Require explicit review; never delete all candidates automatically.
            if (! $this->confirm('Delete ' . $delete . '?', false)) {
                $this->info('No file deleted.');

                return self::SUCCESS;
            }

            // Recheck after the prompt, before deleting the selected file.
            $id = $unused[$delete];

            if (
                ! app()->isDownForMaintenance()
                || ! $disk->exists($delete)
                || $disk->lastModified($delete) > $cutoff
                || isset($this->referencedIds([$id])[$id])
            ) {
                $this->error('The selected file is no longer eligible.');

                return self::FAILURE;
            }

            if (! $disk->delete($delete) || $disk->exists($delete)) {
                $this->error('Could not delete the selected file.');

                return self::FAILURE;
            }

            $this->info('Deleted: ' . $delete);

            return self::SUCCESS;
        }

        $bytes = 0;

        foreach ($unused as $path => $id) {
            $bytes += $disk->size($path);
            $this->line($path);
        }

        $this->info('Candidates: ' . count($unused));
        $this->info('Total bytes: ' . $bytes);
        $this->info('Read-only audit. No files deleted.');

        return self::SUCCESS;
    }

    private function referencedIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $wanted = array_fill_keys($ids, true);
        $referenced = [];

        foreach (self::REFERENCE_COLUMNS as $table => $columns) {
            DB::table($table)
                ->select(['id', ...$columns])
                ->chunkById(100, function ($rows) use ($columns, $wanted, &$referenced): void {
                    foreach ($rows as $row) {
                        foreach ($columns as $column) {
                            $value = $row->{$column};

                            if (! is_string($value) || $value === '') {
                                continue;
                            }

                            preg_match_all(
                                '~' . self::UUID_PATTERN . '~i',
                                rawurldecode($value),
                                $matches
                            );

                            foreach ($matches[0] as $match) {
                                $id = strtolower($match);

                                if (isset($wanted[$id])) {
                                    $referenced[$id] = true;
                                }
                            }
                        }
                    }
                });
        }

        return $referenced;
    }
}
