<?php

declare(strict_types=1);

use App\Models\Card;
use App\Models\Profile;
use App\Services\Subscriptions\CardSubscriptionService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__, 3) . '/vendor/autoload.php';

function signalReady(): void
{
    fwrite(STDERR, 'READY' . PHP_EOL);

    fflush(STDERR);
}

try {
    putenv('APP_ENV=testing');

    $_ENV['APP_ENV'] = 'testing';
    $_SERVER['APP_ENV'] = 'testing';

    $app = require dirname(__DIR__, 3) . '/bootstrap/app.php';

    $app->make(Kernel::class)->bootstrap();

    if (! $app->environment('testing')) {
        throw new RuntimeException(
            'Worker requires the testing environment.'
        );
    }

    if (config('database.default') !== 'mysql') {
        throw new RuntimeException(
            'Worker requires MySQL.'
        );
    }

    $connection = DB::connection();

    if ($connection->getDatabaseName() !== 'nfc_cards_api_testing') {
        throw new RuntimeException(
            'Unsafe database configuration.'
        );
    }

    $database = $connection
        ->selectOne('SELECT DATABASE() AS db')
        ->db;

    $account = $connection
        ->selectOne('SELECT CURRENT_USER() AS account')
        ->account;

    if (
        $database !== 'nfc_cards_api_testing'
        || $account !== 'turitech_testing@localhost'
    ) {
        throw new RuntimeException(
            'Unsafe database connection.'
        );
    }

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
