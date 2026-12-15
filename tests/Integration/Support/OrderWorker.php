<?php

declare(strict_types=1);

use App\Services\Orders\OrderService;
use App\Services\Orders\OrderLifecycleService;
use App\Services\Orders\OrderConfirmationService;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use App\Models\Order;

require __DIR__ . '/WorkerBootstrap.php';

try {
    $app = bootstrapIntegrationWorker();

    Mail::fake();

    $action = $argv[1] ?? null;

    switch ($action) {
        case 'create':
            if ($argc !== 3 && $argc !== 4) {
                throw new InvalidArgumentException(
                    'Invalid order creation arguments.'
                );
            }

            $data = json_decode(
                $argv[2],
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            $service = $app->make(OrderService::class);
            $barrier = $argv[3] ?? null;

            if ($barrier !== null) {
                Order::creating(function () use ($barrier): void {
                    fwrite(STDERR, 'INSERT_READY' . PHP_EOL);
                    fflush(STDERR);

                    $deadline = microtime(true) + 10;

                    while (true) {
                        clearstatcache(true, $barrier);

                        if (is_file($barrier)) {
                            break;
                        }

                        if (microtime(true) >= $deadline) {
                            throw new RuntimeException(
                                'Order creation barrier timed out.'
                            );
                        }

                        usleep(20000);
                    }
                });
            }
            fwrite(STDERR, 'READY' . PHP_EOL);
            fflush(STDERR);

            try {
                $order = $service->create($data);

                $result = [
                    'success' => true,
                    'created' => true,
                    'order_id' => $order->id,
                    'guest_token' => $order->guest_token,
                ];
            } catch (ConflictHttpException $exception) {
                $result = [
                    'success' => true,
                    'created' => false,
                    'status' => 409,
                ];
            }

            break;

        case 'pay':
            if ($argc !== 4) {
                throw new InvalidArgumentException(
                    'Invalid payment arguments.'
                );
            }

            $service = $app->make(
                OrderLifecycleService::class
            );

            fwrite(STDERR, 'READY' . PHP_EOL);
            fflush(STDERR);

            try {
                $order = $service->markAsPaid(
                    (int) $argv[2],
                    (int) $argv[3]
                );

                $result = [
                    'success' => true,
                    'paid' => true,
                    'order_id' => $order->id,
                    'admin_id' => $order->payment_recorded_by_admin_id,
                ];
            } catch (DomainException $exception) {
                $result = [
                    'success' => true,
                    'paid' => false,
                    'message' => $exception->getMessage(),
                ];
            }

            break;

        case 'confirm':
            if ($argc !== 4) {
                throw new InvalidArgumentException(
                    'Invalid confirmation arguments.'
                );
            }

            $service = $app->make(
                OrderConfirmationService::class
            );

            fwrite(STDERR, 'READY' . PHP_EOL);
            fflush(STDERR);

            $confirmed = $service->confirm(
                (int) $argv[2],
                $argv[3]
            );

            $result = [
                'success' => true,
                'confirmed' => $confirmed,
            ];

            break;

        default:
            throw new InvalidArgumentException(
                'Unknown order worker action.'
            );
    }

    echo json_encode(
        $result,
        JSON_THROW_ON_ERROR
    ) . PHP_EOL;

    exit(0);
} catch (Throwable $exception) {
    fwrite(STDERR, json_encode([
        'success' => false,
        'exception' => get_class($exception),
        'message' => $exception->getMessage(),
    ]) . PHP_EOL);

    exit(1);
}
