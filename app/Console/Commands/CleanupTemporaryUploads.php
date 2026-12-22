<?php

namespace App\Console\Commands;

use App\Models\TemporaryUpload;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class CleanupTemporaryUploads extends Command
{
    protected $signature = 'media:cleanup-temporary-uploads';

    protected $description = 'Remove expired temporary uploads safely';

    public function handle(): int
    {
        $deleted = 0;
        $skipped = 0;
        $failed = 0;

        TemporaryUpload::query()
            ->where('expires_at', '<=', now())
            ->select('id')
            ->chunkById(100, function ($uploads) use (
                &$deleted,
                &$skipped,
                &$failed
            ) {
                foreach ($uploads as $candidate) {
                    try {
                        $result = DB::transaction(function () use ($candidate) {
                            $upload = TemporaryUpload::query()
                                ->lockForUpdate()
                                ->find($candidate->id);

                            if (!$upload || !$upload->isExpired()) {
                                return false;
                            }

                            if (!preg_match(
                                '~\Auploads/tmp/[a-zA-Z0-9_-]+\.webp\z~',
                                $upload->path
                            )) {
                                throw new RuntimeException(
                                    'Unsafe temporary upload path.'
                                );
                            }

                            $disk = Storage::disk('public');

                            if ($disk->exists($upload->path)) {
                                if (!$disk->delete($upload->path)) {
                                    throw new RuntimeException(
                                        'Could not delete temporary file.'
                                    );
                                }

                                if ($disk->exists($upload->path)) {
                                    throw new RuntimeException(
                                        'Temporary file still exists.'
                                    );
                                }
                            }

                            if (!$upload->delete()) {
                                throw new RuntimeException(
                                    'Could not delete temporary upload record.'
                                );
                            }

                            return true;
                        });

                        if ($result) {
                            $deleted++;
                        } else {
                            $skipped++;
                        }
                    } catch (Throwable $e) {
                        $failed++;

                        report($e);

                        $this->warn(
                            "Failed to clean upload #{$candidate->id}"
                        );
                    }
                }
            });

        $this->info("Deleted: {$deleted}");
        $this->info("Skipped: {$skipped}");
        $this->info("Failed: {$failed}");

        return $failed > 0
            ? self::FAILURE
            : self::SUCCESS;
    }
}
