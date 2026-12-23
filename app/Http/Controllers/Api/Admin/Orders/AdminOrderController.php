<?php

namespace App\Http\Controllers\Api\Admin\Orders;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Orders\ListOrdersRequest;
use App\Http\Requests\Admin\Orders\UpdateOrderStatusRequest;
use App\Models\Order;
use App\Services\Orders\OrderConfirmationService;
use App\Services\Orders\OrderLifecycleService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use DomainException;
use Throwable;

class AdminOrderController extends Controller
{
    private const ORDER_RELATIONS = [
        'items',
        'user',
        'confirmedByAdmin:id,name',
        'paymentRecordedByAdmin:id,name',
    ];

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
        return $this->orderResponse($order);
    }

    public function updateStatus(
        UpdateOrderStatusRequest $request,
        Order $order,
        OrderLifecycleService $lifecycleService
    ) {
        $data = $request->validated();

        try {
            $order = $lifecycleService->updateStatus(
                (int) $order->id,
                $data['status']
            );
        } catch (DomainException $e) {
            return $this->businessError($e);
        }

        return $this->orderResponse($order, false);
    }

    public function confirmManually(
        Request $request,
        Order $order,
        OrderLifecycleService $lifecycleService
    ) {
        try {
            $order = $lifecycleService->confirmManually(
                (int) $order->id,
                (int) $request->user()->id
            );
        } catch (DomainException $e) {
            return $this->businessError($e);
        }

        return $this->orderResponse($order, false);
    }

    public function markAsPaid(
        Request $request,
        Order $order,
        OrderLifecycleService $lifecycleService
    ) {
        try {
            $order = $lifecycleService->markAsPaid(
                (int) $order->id,
                (int) $request->user()->id
            );
        } catch (DomainException $e) {
            return $this->businessError($e);
        }

        return $this->orderResponse($order);
    }

    public function resendConfirmation(
        Order $order,
        OrderConfirmationService $confirmationService
    ) {
        try {
            $queued = $confirmationService->resend(
                (int) $order->id
            );
        } catch (Throwable $e) {
            Log::error('Admin order confirmation resend failed', [
                'order_id' => $order->id,
                'exception' => get_class($e),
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

    private function orderResponse(
        Order $order,
        bool $includePaymentAdmin = true
    ) {
        $relations = self::ORDER_RELATIONS;

        if (!$includePaymentAdmin) {
            $relations = array_values(array_filter(
                $relations,
                fn($relation) =>
                $relation !== 'paymentRecordedByAdmin:id,name'
            ));
        }

        return response()->json([
            'ok' => true,
            'order' => $order->load($relations),
        ]);
    }

    private function businessError(DomainException $e)
    {
        return response()->json([
            'message' => $e->getMessage(),
        ], 422);
    }
}
