<?php

namespace Tests\Integration;

use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

abstract class ConcurrencyTestCase extends IntegrationTestCase
{
    protected function createWorker(array $arguments): Process
    {
        $process = new Process([
            PHP_BINARY,
            base_path('tests/Integration/Support/SubscriptionWorker.php'),
            ...$arguments,
        ], base_path());

        $process->setTimeout(30);

        return $process;
    }

    protected function runConcurrentWorkers(int $profileId, Process ...$workers): void
    {
        DB::beginTransaction();

        try {
            DB::table('profiles')
                ->where('id', $profileId)
                ->lockForUpdate()
                ->first();

            foreach ($workers as $worker) {
                $worker->start();
            }

            foreach ($workers as $worker) {
                $this->waitUntilReady($worker);
            }

            foreach ($workers as $worker) {
                $this->assertTrue(
                    $worker->isRunning(),
                    'Worker stopped before releasing the lock.'
                );
            }
        } finally {
            DB::rollBack();
        }

        foreach ($workers as $worker) {
            $worker->wait();

            $this->assertTrue(
                $worker->isSuccessful(),
                $worker->getErrorOutput()
            );
        }
    }

    protected function workerResult(Process $worker): array
    {
        return json_decode(
            $worker->getOutput(),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
    }

    private function waitUntilReady(Process $process, float $timeout = 10.0): void
    {
        $deadline = microtime(true) + $timeout;

        while (microtime(true) < $deadline) {
            $process->checkTimeout();

            $output = $process->getErrorOutput();

            if (preg_match('/^READY\r?$/m', $output) === 1) {
                return;
            }

            if (! $process->isRunning()) {
                $this->fail(
                    'Worker stopped before sending READY: '
                        . $process->getErrorOutput()
                );
            }

            usleep(10000);
        }

        $this->fail(
            'Worker did not send READY within the timeout: '
                . $process->getErrorOutput()
        );
    }
}
