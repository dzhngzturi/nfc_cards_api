<?php

declare(strict_types=1);

use App\Models\Card;
use App\Models\Profile;
use App\Services\Subscriptions\CardSubscriptionService;

require __DIR__ . '/WorkerBootstrap.php';

function signalReady(): void
{
    fwrite(STDERR, 'READY' . PHP_EOL);

    fflush(STDERR);
}

try {
    $app = bootstrapIntegrationWorker();

    $service = $app->make(CardSubscriptionService::class);

    $action = $argv[1] ?? null;

    switch ($action) {
        case 'renew':
            if ($argc !== 7) {
                throw new InvalidArgumentException(
                    'Invalid renewal arguments.'
                );
            }

            $profile = Profile::findOrFail((int) $argv[2]);

            signalReady();

            $subscription = $service->renew(
                $profile,
                (int) $argv[3],
                $argv[4],
                $argv[5],
                (int) $argv[6]
            );

            $result = [
                'success' => true,
                'subscription_id' => $subscription->id,
            ];

            break;

        case 'activate':
            if ($argc !== 3) {
                throw new InvalidArgumentException(
                    'Invalid activation arguments.'
                );
            }

            $card = Card::findOrFail((int) $argv[2]);

            signalReady();

            $service->activateIncludedSubscription($card);

            $result = [
                'success' => true,
                'card_id' => $card->id,
            ];

            break;

        default:
            throw new InvalidArgumentException(
                'Unknown worker action.'
            );
    }

    echo json_encode($result, JSON_THROW_ON_ERROR) . PHP_EOL;

    exit(0);
} catch (Throwable $exception) {
    fwrite(STDERR, json_encode([
        'success' => false,
        'exception' => get_class($exception),
        'message' => $exception->getMessage(),
    ]) . PHP_EOL);

    exit(1);
}
