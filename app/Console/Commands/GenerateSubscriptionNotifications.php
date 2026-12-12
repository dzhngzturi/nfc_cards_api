<?php

namespace App\Console\Commands;

use App\Services\Subscriptions\SubscriptionNotificationService;
use Illuminate\Console\Command;

class GenerateSubscriptionNotifications extends Command
{
    protected $signature = 'subscriptions:generate-notifications';

    protected $description = 'Generate notifications for expiring subscriptions';

    public function handle(
        SubscriptionNotificationService $service
    ): int {
        $this->info('Checking expiring subscriptions...');

        $created = $service->generate();

        $this->info("Created {$created} subscription notifications.");

        return self::SUCCESS;
    }
}
