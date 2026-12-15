<?php

namespace Tests\Integration;

use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\Integration\Support\ConcurrentProcessRunner;

abstract class ConcurrencyTestCase extends IntegrationTestCase
{
    private ConcurrentProcessRunner $runner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->runner = new ConcurrentProcessRunner();
    }

    protected function createWorker(array $arguments, string $script = 'SubscriptionWorker.php'): Process
    {
        return $this->runner->create([
            PHP_BINARY,
            base_path('tests/Integration/Support/' . $script),
            ...$arguments,
        ]);
    }

    protected function runConcurrentWorkers(int $profileId, Process ...$workers): void
    {
        $this->runWithLock('profiles', $profileId, ...$workers);
    }

    protected function runWithLock(string $table, int $id, Process ...$workers): void
    {
        DB::beginTransaction();
        try {
            $this->assertNotNull(DB::table($table)->where('id', $id)->lockForUpdate()->first());
            foreach ($workers as $worker) {
                $this->runner->startProcess($worker);
            }
            $this->runner->waitUntil(function () use ($workers): bool {
                foreach ($workers as $worker) {
                    if (preg_match('/^READY\r?$/m', $worker->getErrorOutput()) !== 1) {
                        return false;
                    }
                }
                return true;
            });
            foreach ($workers as $worker) {
                $this->assertTrue($worker->isRunning());
            }
        } finally {
            DB::rollBack();
        }
        foreach ($workers as $worker) {
            $worker->wait();
            $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput());
        }
    }

    protected function runWithBarrier(
        string $barrier,
        Process ...$workers
    ): void {
        try {
            foreach ($workers as $worker) {
                $this->runner->startProcess($worker);
            }

            $this->runner->waitUntil(
                function () use ($workers): bool {
                    foreach ($workers as $worker) {
                        if (
                            preg_match(
                                '/^INSERT_READY\r?$/m',
                                $worker->getErrorOutput()
                            ) !== 1
                        ) {
                            return false;
                        }
                    }

                    return true;
                }
            );

            foreach ($workers as $worker) {
                $this->assertTrue($worker->isRunning());
            }

            $this->assertTrue(touch($barrier));

            foreach ($workers as $worker) {
                $worker->wait();

                $this->assertTrue(
                    $worker->isSuccessful(),
                    $worker->getErrorOutput()
                );
            }
        } finally {
            $this->runner->stopAll();

            if (is_file($barrier)) {
                unlink($barrier);
            }
        }
    }

    protected function workerResult(Process $worker): array
    {
        return $this->runner->result($worker);
    }

    protected function tearDown(): void
    {
        try {
            if (isset($this->runner)) {
                $this->runner->stopAll();
            }
        } finally {
            parent::tearDown();
        }
    }
}
