<?php

namespace App\Http\Controllers\Api\Orders;

use App\Http\Controllers\Controller;
use App\Http\Requests\Orders\ConfirmOrderRequest;
use App\Http\Requests\Orders\StoreOrderRequest;
use App\Models\Order;
use App\Services\Orders\OrderConfirmationService;
use App\Services\Orders\OrderService;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function store(StoreOrderRequest $request, OrderService $orderService, OrderConfirmationService $confirmationService)
    {
        $user = $request->user('sanctum');

        // Guests may order without credentials. A request explicitly sent
        // with a revoked/invalid bearer token must not silently become a
        // guest order, because the idempotency fingerprint is owner-scoped.
        if ($request->bearerToken() !== null && $user === null) {
            return response()->json([
                'message' => 'Невалидна потребителска сесия. Влез отново.',
            ], 401);
        }

        $order = $orderService->create(
            $request->validated(),
            $user
        );

        return response()->json([
            'order' => [
                'id' => $order->id,
                'status' => $order->status,
                'payment_status' => $order->payment_status,
                'currency' => $order->currency,
                'total_cents' => $order->total_cents,
                'guest_token' => $order->guest_token,
                'email_confirmed' => (bool) $order->email_confirmed_at,
            ],
            'confirm_url' => app()->environment('local')
                ? $confirmationService->confirmationUrl($order)
                : null,
        ], 201);
    }

    public function confirm(ConfirmOrderRequest $request, OrderConfirmationService $confirmationService)
    {
        $data = $request->validated();

        $confirmed = $confirmationService->confirm(
            (int) $data['order_id'],
            $data['token']
        );

        if (!$confirmed) {
            return response()->json([
                'message' => 'Линкът за потвърждение е невалиден или вече е използван.',
            ], 422);
        }

        return response()->json([
            'ok' => true,
        ]);
    }

    public function show(Request $request, int $id)
    {
        $order = Order::with('items')->findOrFail($id);

        $user = $request->user('sanctum');

        if ($user) {
            if ((int) $order->user_id !== (int) $user->id) {
                return response()->json([
                    'message' => 'Forbidden',
                ], 403);
            }
        } else {
            $guestToken = $request->header('X-Guest-Token')
                ?: $request->query('guest_token');

            if (
                $order->user_id !== null ||
                !is_string($guestToken) ||
                !$guestToken ||
                !$order->guest_token ||
                !hash_equals($order->guest_token, $guestToken)
            ) {
                return response()->json([
                    'message' => 'Forbidden',
                ], 403);
            }
        }

        return response()->json([
            'order' => $order,
        ]);
    }
}
