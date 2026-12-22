<?php

declare(strict_types=1);

use App\Models\Inquiry;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;

require __DIR__ . '/WorkerBootstrap.php';

try {
    if ($argc !== 5) {
        throw new InvalidArgumentException('Invalid inquiry worker arguments.');
    }

    $app = bootstrapIntegrationWorker();

    // Ensure the shared lock uses the guarded test database.
    config([
        'cache.stores.database.connection' => null,
        'cache.stores.database.lock_connection' => null,
        'cache.stores.database.lock_table' => 'cache_locks',
        'cache.prefix' => $argv[4],
    ]);

    $payload = json_decode($argv[1], true, 512, JSON_THROW_ON_ERROR);
    $ip = $argv[2];
    $barrier = $argv[3];

    Inquiry::creating(function () use ($barrier): void {
        fwrite(STDERR, 'INSERT_READY' . PHP_EOL);
        fflush(STDERR);
        $deadline = microtime(true) + 15;

        while (true) {
            clearstatcache(true, $barrier);

            if (is_file($barrier)) {
                break;
            }

            if (microtime(true) >= $deadline) {
                throw new RuntimeException('Inquiry creation barrier timed out.');
            }

            usleep(20000);
        }
    });

    $request = Request::create(
        '/api/public/inquiries',
        'POST',
        $payload,
        [],
        [],
        ['REMOTE_ADDR' => $ip, 'HTTP_ACCEPT' => 'application/json']
    );

    $kernel = $app->make(Kernel::class);
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);

    echo json_encode([
        'success' => true,
        'status' => $response->getStatusCode(),
    ], JSON_THROW_ON_ERROR) . PHP_EOL;

    exit(0);
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage() . PHP_EOL);
    exit(1);
}
