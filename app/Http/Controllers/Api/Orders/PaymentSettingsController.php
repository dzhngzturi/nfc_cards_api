<?php

namespace App\Http\Controllers\Api\Orders;

use App\Http\Controllers\Controller;
use App\Models\SiteSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PaymentSettingsController extends Controller
{
    // Публично: активните методи за клиентите
    public function publicIndex(): JsonResponse
    {
        return response()->json([
            'payment_methods' => SiteSetting::paymentMethods(),
        ]);
    }

    // Админ: текущите настройки
    public function index(): JsonResponse
    {
        return response()->json([
            'payment_methods' => SiteSetting::paymentMethods(),
        ]);
    }

    // Админ: записване на настройките
    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'cash_on_delivery' => ['required', 'boolean'],
            'bank_transfer' => ['required', 'boolean'],
        ]);

        if (
            ! $data['cash_on_delivery'] &&
            ! $data['bank_transfer']
        ) {
            throw ValidationException::withMessages([
                'payment_methods' =>
                'Трябва да има поне един активен начин на плащане.',
            ]);
        }

        $methods = [
            'cash_on_delivery' => (bool) $data['cash_on_delivery'],
            'bank_transfer' => (bool) $data['bank_transfer'],
        ];

        DB::transaction(function () use ($methods) {
            SiteSetting::query()->updateOrCreate(
                ['key' => 'payment_methods'],
                ['value' => $methods]
            );
        });

        return response()->json([
            'ok' => true,
            'payment_methods' => $methods,
        ]);
    }
}
