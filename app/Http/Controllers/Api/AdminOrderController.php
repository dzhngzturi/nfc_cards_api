<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use App\Services\Orders\OrderConfirmationService;

class AdminOrderController extends Controller
{
    private const TRANSITIONS = [
        'pending' => ['confirmed', 'cancelled'],
        'confirmed' => ['processing', 'cancelled'],
        'processing' => ['shipped', 'cancelled'],
        'shipped' => ['completed'],
        'completed' => [],
        'cancelled' => [],
    ];

    public function index(Request $request)
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::in(array_keys(self::TRANSITIONS))],
            'q' => ['nullable', 'string', 'max:255'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = Order::query()
            ->withCount('items');

        if (!empty($data['status'])) {
            $query->where('status', $data['status']);
        }

        $search = trim($data['q'] ?? '');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('customer_name', 'like', "%{$search}%")
                    ->orWhere('customer_email', 'like', "%{$search}%")
                    ->orWhere('customer_phone', 'like', "%{$search}%");

                if (ctype_digit($search)) {
                    $q->orWhere('id', (int) $search);
                }
            });
        }

        return response()->json([
            'ok' => true,
            'orders' => $query
                ->orderByDesc('id')
                ->paginate($data['per_page'] ?? 20),
        ]);
    }


    public function show(Order $order)
    {
        return response()->json([
            'ok' => true,
            'order' => $order->load([
                'items',
                'user',
                'confirmedByAdmin:id,name',
                'paymentRecordedByAdmin:id,name',
            ]),
        ]);
    }


    public function updateStatus(Request $request, Order $order)
    {
        $data = $request->validate([
            'status' => [
                'required',
                Rule::in(array_keys(self::TRANSITIONS)),
            ],
        ]);

        $next = $data['status'];

        return DB::transaction(
            function () use ($order, $next) {
                $order = Order::query()
                    ->whereKey($order->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $allowed = self::TRANSITIONS[$order->status] ?? [];

                if (!in_array($next, $allowed, true)) {
                    return response()->json([
                        'message' => 'Invalid order status transition.',
                    ], 422);
                }

                if (
                    $next === 'confirmed' &&
                    $order->email_confirmed_at === null
                ) {
                    return response()->json([
                        'message' => 'Customer email is not confirmed.',
                    ], 422);
                }

                $order->update(['status' => $next]);

                return response()->json([
                    'ok' => true,
                    'order' => $order->load(['items', 'user', 'confirmedByAdmin:id,name']),
                ]);
            }
        );
    }


    public function confirmManually(Request $request, Order $order)
    {
        return DB::transaction(
            function () use ($request, $order) {
                $order = Order::query()
                    ->whereKey($order->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($order->status !== 'pending') {
                    return response()->json([
                        'message' => 'Only pending orders can be confirmed manually.',
                    ], 422);
                }

                $order->update([
                    'status' => 'confirmed',
                    'admin_confirmed_at' => now(),
                    'confirmed_by_admin_id' => $request->user()->id,
                ]);

                return response()->json([
                    'ok' => true,
                    'order' => $order->load(['items', 'user', 'confirmedByAdmin:id,name']),
                ]);
            }
        );
    }


    public function markAsPaid(Request $request, Order $order)
    {
        return \Illuminate\Support\Facades\DB::transaction(
            function () use ($request, $order) {
                $order = Order::query()
                    ->whereKey($order->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($order->payment_status === 'paid') {
                    return response()->json([
                        'message' => 'Поръчката вече е отбелязана като платена.',
                    ], 422);
                }

                if ($order->status === 'cancelled') {
                    return response()->json([
                        'message' => 'Отказана поръчка не може да бъде отбелязана като платена.',
                    ], 422);
                }

                if ($order->payment_status !== 'unpaid') {
                    return response()->json([
                        'message' => 'Текущият статус на плащането не позволява ръчно потвърждение.',
                    ], 422);
                }

                $order->update([
                    'payment_status' => 'paid',
                    'paid_at' => now(),
                    'payment_recorded_by_admin_id' => $request->user()->id,
                ]);

                return response()->json([
                    'ok' => true,
                    'order' => $order->load([
                        'items',
                        'user',
                        'confirmedByAdmin:id,name',
                        'paymentRecordedByAdmin:id,name',
                    ]),
                ]);
            }
        );
    }


    public function resendConfirmation(Order $order)
    {
        if (
            $order->email_confirmed_at !== null ||
            in_array($order->status, ['completed', 'cancelled'], true)
        ) {
            return response()->json([
                'message' => 'Confirmation email cannot be resent.',
            ], 422);
        }

        // При липсващ токен генерираме нов.
        if (!$order->email_confirm_token) {
            $order->email_confirm_token = Str::random(48);
            $order->save();
        }

        try {
            app(OrderConfirmationService::class)->queue($order);
        } catch (\Throwable $e) {
            Log::error('Admin order confirmation resend failed', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'message' => 'Failed to queue confirmation email.',
            ], 503);
        }
        return response()->json([
            'ok' => true,
            'message' => 'Confirmation email queued.',
        ]);
    }
}
