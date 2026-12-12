<?php

namespace App\Console\Commands;

use App\Services\Subscriptions\SubscriptionNotificationSender;
use Illuminate\Console\Command;

class SendSubscriptionNotifications extends Command
{
    protected $signature = 'subscriptions:send-notifications';

    protected $description = 'Send pending subscription notifications and process scheduled retries';

    public function handle(
        SubscriptionNotificationSender $sender
    ): int {
        $this->info('Processing subscription notifications...');

        $sent = $sender->sendPending();

        $this->info("Successfully sent {$sent} subscription notifications.");

        return self::SUCCESS;
    }
}
