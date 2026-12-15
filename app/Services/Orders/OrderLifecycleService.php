<?php

namespace App\Services\Orders;

use App\Models\Order;
use App\Support\OrderStatus;
use Illuminate\Support\Facades\DB;
use DomainException;

class OrderLifecycleService
{
    public function updateStatus(
        int $orderId,
        string $next
    ): Order {
        return DB::transaction(function () use ($orderId, $next) {
            $order = $this->lockOrder($orderId);

            $allowed = OrderStatus::TRANSITIONS[$order->status] ?? [];

            if (!in_array($next, $allowed, true)) {
                throw new DomainException(
                    'Invalid order status transition.'
                );
            }

            if (
                $next === 'confirmed' &&
                $order->email_confirmed_at === null
            ) {
                throw new DomainException(
                    'Customer email is not confirmed.'
                );
            }

            $order->update([
                'status' => $next,
            ]);

            return $order;
        });
    }

    public function confirmManually(
        int $orderId,
        int $adminId
    ): Order {
        return DB::transaction(function () use ($orderId, $adminId) {
            $order = $this->lockOrder($orderId);

            if ($order->status !== 'pending') {
                throw new DomainException(
                    'Only pending orders can be confirmed manually.'
                );
            }

            $order->update([
                'status' => 'confirmed',
                'admin_confirmed_at' => now(),
                'confirmed_by_admin_id' => $adminId,
            ]);

            return $order;
        });
    }

    public function markAsPaid(
        int $orderId,
        int $adminId
    ): Order {
        return DB::transaction(function () use ($orderId, $adminId) {
            $order = $this->lockOrder($orderId);

            if ($order->payment_status === 'paid') {
                throw new DomainException(
                    'Поръчката вече е отбелязана като платена.'
                );
            }

            if ($order->status === 'cancelled') {
                throw new DomainException(
                    'Отказана поръчка не може да бъде отбелязана като платена.'
                );
            }

            if ($order->payment_status !== 'unpaid') {
                throw new DomainException(
                    'Текущият статус на плащането не позволява ръчно потвърждение.'
                );
            }

            $order->update([
                'payment_status' => 'paid',
                'paid_at' => now(),
                'payment_recorded_by_admin_id' => $adminId,
            ]);

            return $order;
        });
    }

    private function lockOrder(int $orderId): Order
    {
        return Order::query()
            ->lockForUpdate()
            ->findOrFail($orderId);
    }
}
