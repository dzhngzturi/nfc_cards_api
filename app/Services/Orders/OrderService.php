<?php

namespace App\Services\Orders;

use App\Models\Order;
use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

class OrderService
{
    public function __construct(
        private readonly OrderPricingService $pricingService,
        private readonly OrderCustomizationService $customizationService,
        private readonly OrderConfirmationService $confirmationService,
        private readonly OrderRequestFingerprint $fingerprint
    ) {}

    public function create(array $data, ?User $user = null): Order
    {
        $key = $data['idempotency_key'] ?? null;

        $requestHash = $key !== null
            ? $this->fingerprint->generate($data, $user?->id)
            : null;

        if ($key !== null) {
            $existing = $this->findExistingOrder(
                $key,
                $requestHash,
                $user
            );

            if ($existing !== null) {
                return $existing;
            }
        }

        $paymentMethods = SiteSetting::paymentMethods();

        if (!($paymentMethods[$data['payment_method']] ?? false)) {
            throw ValidationException::withMessages([
                'payment_method' => [
                    'Избраният начин на плащане не е наличен.',
                ],
            ]);
        }

        $pricing = $this->pricingService->resolve($data['items']);

        $resolvedItems = $pricing['items'];
        $subtotalCents = $pricing['subtotal_cents'];

        $createdPaths = [];

        try {
            $order = DB::transaction(function () use (
                $data,
                $user,
                $key,
                $requestHash,
                $resolvedItems,
                $subtotalCents,
                &$createdPaths
            ) {
                $order = Order::create([
                    'user_id' => $user?->id,

                    'guest_token' => $user
                        ? null
                        : Str::uuid()->toString(),

                    'idempotency_key' => $key,
                    'request_hash' => $requestHash,

                    'status' => 'pending',
                    'payment_status' => 'unpaid',
                    'payment_provider' => $data['payment_method'],
                    'payment_ref' => null,

                    'currency' => 'EUR',
                    'subtotal_cents' => $subtotalCents,
                    'shipping_cents' => 0,
                    'discount_cents' => 0,
                    'total_cents' => $subtotalCents,

                    'customer_name' => $data['customer_name'],
                    'customer_email' => $data['customer_email'],
                    'customer_phone' => $data['customer_phone'],
                    'shipping_address' => $data['shipping_address'],

                    'email_confirm_token' => Str::random(48),
                    'email_confirmed_at' => null,
                    // Save the enqueue intent in the same transaction as the order.
                    'confirmation_email_pending' => true,
                ]);

                foreach ($resolvedItems as $index => $item) {
                    $item['customization'] =
                        $this->customizationService->persist(
                            $item['customization'],
                            (int) $order->id,
                            $createdPaths,
                            $index,
                            $user
                        );

                    $order->items()->create($item);
                }

                return $order->fresh(['items']);
            });
        } catch (UniqueConstraintViolationException $e) {
            $this->customizationService->cleanup($createdPaths);

            if ($key !== null) {
                $existing = $this->findExistingOrder(
                    $key,
                    $requestHash,
                    $user
                );

                if ($existing !== null) {
                    return $existing;
                }
            }

            throw $e;
        } catch (Throwable $e) {
            $this->customizationService->cleanup($createdPaths);

            throw $e;
        }

        DB::afterCommit(function () use ($order) {
            try {
                $this->confirmationService->queue($order);
            } catch (Throwable $e) {
                Log::error('Order confirmation email queue failed', [
                    'order_id' => $order->id,
                    'exception' => get_class($e),
                ]);
            }
        });

        return $order;
    }

    private function findExistingOrder(
        string $key,
        string $requestHash,
        ?User $user
    ): ?Order {
        $order = Order::query()
            ->useWritePdo()
            ->where('idempotency_key', $key)
            ->first();

        if ($order === null) {
            return null;
        }

        $sameOwner = $user !== null
            ? $order->user_id !== null
            && (int) $order->user_id === (int) $user->id
            : $order->user_id === null
            && !empty($order->guest_token);

        if (
            !$sameOwner ||
            !$order->request_hash ||
            !hash_equals($order->request_hash, $requestHash)
        ) {
            throw new ConflictHttpException(
                'Този ключ вече е използван за друга заявка.'
            );
        }

        return $order->load('items');
    }
}
