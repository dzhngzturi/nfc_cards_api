<?php

declare(strict_types=1);

namespace Tests\Integration\Support;

use RuntimeException;
use Symfony\Component\Process\Process;

final class ConcurrentProcessRunner
{
    /**
     * @var list<Process>
     */
    private array $processes = [];

    public function start(array $command): Process
    {
        $process = $this->create($command);
        $this->startProcess($process);
        return $process;
    }

    public function create(array $command): Process
    {
        $process = new Process(
            $command,
            base_path()
        );

        $process->setTimeout(30);

        return $process;
    }

    public function startProcess(Process $process): void
    {
        $this->processes[] = $process;

        $process->start();
    }

    public function waitUntil(
        callable $condition,
        float $timeout = 10.0
    ): void {
        $deadline = hrtime(true)
            + (int) ($timeout * 1_000_000_000);

        while (hrtime(true) < $deadline) {
            foreach ($this->processes as $process) {
                $process->checkTimeout();

                if (!$process->isRunning()) {
                    throw new RuntimeException(
                        'Worker exited before synchronization: '
                            . $process->getErrorOutput()
                            . $process->getOutput()
                    );
                }
            }

            if ($condition()) {
                return;
            }

            usleep(20000);
        }

        throw new RuntimeException(
            'Concurrency synchronization timed out.'
        );
    }

    public function result(Process $process): array
    {
        $process->wait();

        if (!$process->isSuccessful()) {
            throw new RuntimeException(
                'Worker failed: '
                    . $process->getErrorOutput()
            );
        }

        $result = json_decode(
            $process->getOutput(),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        if (
            !is_array($result)
            || ($result['success'] ?? false) !== true
        ) {
            throw new RuntimeException(
                'Invalid worker response.'
            );
        }

        return $result;
    }

    public function stopAll(): void
    {
        foreach ($this->processes as $process) {
            $process->stop();
        }

        $this->processes = [];
    }
}
