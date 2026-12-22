<?php

namespace App\Services\Orders;

use App\Mail\ConfirmOrderMail;
use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class OrderConfirmationService
{
    public function queue(Order $order): void
    {
        if ($order->email_confirmed_at !== null) {
            throw new \LogicException(
                'Order email is already confirmed.'
            );
        }

        if (!$order->email_confirm_token) {
            throw new \LogicException(
                'Order confirmation token is missing.'
            );
        }

        $confirmUrl = $this->confirmationUrl($order);

        Mail::to($order->customer_email)
            ->queue(new ConfirmOrderMail($order, $confirmUrl));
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
                $order->save();
            }

            DB::afterCommit(function () use ($order) {
                $this->queue($order);
            });

            return true;
        });
    }
}
