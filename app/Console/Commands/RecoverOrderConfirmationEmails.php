<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Services\Orders\OrderConfirmationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class RecoverOrderConfirmationEmails extends Command
{
    protected $signature = 'orders:recover-confirmation-emails';

    protected $description = 'Recover order confirmation emails that could not be queued';

    public function handle(OrderConfirmationService $confirmation): int
    {
        $queued = 0;
        $failed = 0;

        Order::query()
            ->where('confirmation_email_pending', true)
            ->select('id')
            ->chunkById(100, function ($orders) use ($confirmation, &$queued, &$failed): void {
                foreach ($orders as $order) {
                    try {
                        if ($confirmation->queue($order)) {
                            $queued++;
                        }
                    } catch (Throwable $e) {
                        $failed++;

                        // Do not write a job payload or confirmation token to logs.
                        Log::warning('Order confirmation email recovery failed', [
                            'order_id' => $order->id,
                            'exception' => get_class($e),
                        ]);
                    }
                }
            });

        $this->info("Queued: {$queued}");
        $this->info("Failed: {$failed}");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
