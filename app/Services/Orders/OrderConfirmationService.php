<?php

namespace App\Services\Orders;

use App\Mail\ConfirmOrderMail;
use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use RuntimeException;

class OrderConfirmationService
{
    /**
     * Attempt a recorded enqueue intent. The order row lock serializes the
     * request callback, scheduled recovery and any administrator resend.
     */
    public function queue(Order $order): bool
    {
        return DB::transaction(function () use ($order): bool {
            $current = Order::query()
                ->lockForUpdate()
                ->find($order->getKey());

            if ($current === null || !$current->confirmation_email_pending) {
                return false;
            }

            // Clearing the intent and writing the database queue job take
            // place in the same transaction when both use the same connection.
            // If enqueue throws, the pending flag is rolled back to true.
            if (!$current->update(['confirmation_email_pending' => false])) {
                throw new RuntimeException('Could not update confirmation queue state.');
            }

            if (
                $current->email_confirmed_at !== null ||
                in_array($current->status, ['completed', 'cancelled'], true) ||
                !$current->email_confirm_token
            ) {
                return false;
            }

            $mail = new ConfirmOrderMail(
                $current,
                $this->confirmationUrl($current)
            );

            // The order itself has already been committed. Do not defer
            // enqueue until AFTER this recovery transaction commits.
            Mail::to($current->customer_email)->queue($mail->beforeCommit());

            return true;
        });
    }

    public function confirmationUrl(Order $order): string
    {
        return rtrim(config('app.frontend_url'), '/')
            . '/order-confirm?'
            . http_build_query([
                'order_id' => $order->id,
                'token' => $order->email_confirm_token,
            ]);
    }

    public function confirm(int $orderId, string $token): bool
    {
        return DB::transaction(function () use ($orderId, $token) {
            $order = Order::query()
                ->lockForUpdate()
                ->findOrFail($orderId);

            if (
                in_array($order->status, ['completed', 'cancelled'], true) ||
                $order->email_confirmed_at !== null ||
                !$order->email_confirm_token ||
                !hash_equals($order->email_confirm_token, $token)
            ) {
                return false;
            }

            $order->update([
                'email_confirmed_at' => now(),
                'email_confirm_token' => null,
                'confirmation_email_pending' => false,
            ]);

            return true;
        });
    }

    public function resend(int $orderId): bool
    {
        return DB::transaction(function () use ($orderId) {
            $order = Order::query()
                ->lockForUpdate()
                ->findOrFail($orderId);

            if (
                $order->email_confirmed_at !== null ||
                in_array($order->status, [
                    'completed',
                    'cancelled',
                ], true)
            ) {
                return false;
            }

            if (!$order->email_confirm_token) {
                $order->email_confirm_token = Str::random(48);
            }

            // Persist even if the after-commit enqueue attempt fails.
            $order->confirmation_email_pending = true;

            if (!$order->save()) {
                throw new RuntimeException('Could not save confirmation queue state.');
            }

            DB::afterCommit(function () use ($order) {
                $this->queue($order);
            });

            return true;
        });
    }
}
