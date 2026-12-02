<?php

namespace App\Services\Orders;

use App\Mail\ConfirmOrderMail;
use App\Models\Order;
use Illuminate\Support\Facades\Mail;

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
        return rtrim(config('app.url'), '/')
            . '/api/orders/confirm?'
            . http_build_query([
                'order_id' => $order->id,
                'token' => $order->email_confirm_token,
            ]);
    }
}
