<?php

namespace App\Http\Controllers\Api\Admin\Orders;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Http\Requests\Admin\Orders\ListOrdersRequest;
use App\Http\Requests\Admin\Orders\UpdateOrderStatusRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Support\OrderStatus;
use App\Services\Orders\OrderConfirmationService;

class AdminOrderController extends Controller
{

    public function index(ListOrdersRequest $request)
    {
        $data = $request->validated();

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


    public function updateStatus(UpdateOrderStatusRequest $request, Order $order)
    {
        $data = $request->validated();

        $next = $data['status'];

        return DB::transaction(
            function () use ($order, $next) {
                $order = Order::query()
                    ->whereKey($order->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $allowed = OrderStatus::TRANSITIONS[$order->status] ?? [];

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
        return DB::transaction(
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



    public function resendConfirmation(
        Order $order,
        OrderConfirmationService $confirmationService
    ) {
        try {
            $queued = $confirmationService->resend($order->id);
        } catch (\Throwable $e) {
            Log::error('Admin order confirmation resend failed', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'message' => 'Неуспешно изпращане на имейл за потвърждение.',
            ], 503);
        }

        if (!$queued) {
            return response()->json([
                'message' => 'Имейлът за потвърждение не може да бъде изпратен повторно.',
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'message' => 'Имейлът за потвърждение е добавен в опашката.',
        ]);
    }
}
