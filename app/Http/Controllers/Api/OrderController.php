<?php

namespace App\Http\Controllers\Api;

use App\Models\Product;
use Illuminate\Validation\ValidationException;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductVariant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use App\Services\Orders\OrderConfirmationService;
use Illuminate\Support\Facades\Storage;
use App\Models\SiteSetting;

class OrderController extends Controller
{

    public function store(Request $request)
    {
        $data = $request->validate([
            'customer_name' => ['required', 'string', 'max:255'],
            'customer_email' => ['required', 'email', 'max:255'],
            'customer_phone' => ['required', 'string', 'max:255'],
            'shipping_address' => ['required', 'string', 'max:500'],
            'currency' => ['nullable', 'in:EUR'],
            'payment_method' => [
                'required',
                'string',
                'in:cash_on_delivery,bank_transfer',
            ],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.product_id' => ['nullable', 'integer', 'min:1'],
            'items.*.product_variant_id' => ['nullable', 'integer', 'min:1'],
            'items.*.quantity' => [
                'required',
                'integer',
                'min:1',
                'max:100',
            ],
            'items.*.customization' => [
                'nullable',
                'string',
                'max:5000',
            ],
        ]);

        $paymentMethods = SiteSetting::paymentMethods();

        if (!($paymentMethods[$data['payment_method']] ?? false)) {
            throw ValidationException::withMessages([
                'payment_method' => [
                    'Избраният начин на плащане не е наличен.',
                ],
            ]);
        }

        $user = $request->user('sanctum');

        $variantIds = collect($data['items'])
            ->pluck('product_variant_id')
            ->filter(fn($id) => $id !== null)
            ->unique()
            ->values();

        $productIds = collect($data['items'])
            ->pluck('product_id')
            ->filter(fn($id) => $id !== null)
            ->unique()
            ->values();

        $variants = ProductVariant::query()
            ->with('product')
            ->whereIn('id', $variantIds)
            ->where('is_active', true)
            ->whereHas('product', function ($query) {
                $query->where('is_active', true);
            })
            ->get()
            ->keyBy('id');

        $products = Product::query()
            ->whereIn('id', $productIds)
            ->where('is_active', true)
            ->get()
            ->keyBy('id');

        $resolvedItems = [];
        $subtotalCents = 0;

        foreach ($data['items'] as $index => $item) {
            $variantId = $item['product_variant_id'] ?? null;
            $productId = $item['product_id'] ?? null;

            if ($variantId === null && $productId === null) {
                throw ValidationException::withMessages([
                    "items.{$index}" => [
                        'Product or product variant is required.',
                    ],
                ]);
            }

            $variant = null;
            $product = null;

            if ($variantId !== null) {
                $variant = $variants->get($variantId);

                if (! $variant) {
                    throw ValidationException::withMessages([
                        "items.{$index}.product_variant_id" => [
                            'Invalid or inactive product variant.',
                        ],
                    ]);
                }

                $product = $variant->product;

                if (
                    $productId !== null &&
                    (int) $product->id !== (int) $productId
                ) {
                    throw ValidationException::withMessages([
                        "items.{$index}.product_variant_id" => [
                            'Variant does not belong to the selected product.',
                        ],
                    ]);
                }

                $unitPrice = (int) $variant->price_cents;
            } else {
                $product = $products->get($productId);

                if (! $product) {
                    throw ValidationException::withMessages([
                        "items.{$index}.product_id" => [
                            'Invalid or inactive product.',
                        ],
                    ]);
                }

                // Products with active variants require a selection.
                if ($product->variants()->where('is_active', true)->exists()) {
                    throw ValidationException::withMessages([
                        "items.{$index}.product_variant_id" => [
                            'Select a product variant.',
                        ],
                    ]);
                }

                $unitPrice = (int) $product->price_cents;
            }

            if ($unitPrice < 0) {
                throw ValidationException::withMessages([
                    "items.{$index}" => ['Invalid product price.'],
                ]);
            }

            $quantity = (int) $item['quantity'];
            $lineTotal = $unitPrice * $quantity;

            $subtotalCents += $lineTotal;

            $resolvedItems[] = [
                'product_id' => $product->id,
                'product_name' => $product->name,
                'product_variant_id' => $variant?->id,
                'variant_name' => $variant?->name,
                'image_front' => $variant && is_array($variant->images)
                    ? ($variant->images['front'] ?? null)
                    : null,
                'quantity' => $quantity,
                'unit_price_cents' => $unitPrice,
                'line_total_cents' => $lineTotal,
                'customization' => $item['customization'] ?? null,
            ];
        }

        $createdPaths = [];

        try {
            $result = DB::transaction(function () use (
                $data,
                $user,
                $resolvedItems,
                $subtotalCents,
                &$createdPaths
            ) {
                $order = Order::create([
                    'user_id' => $user?->id,
                    'guest_token' => $user ? null : Str::uuid()->toString(),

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
                ]);

                foreach ($resolvedItems as $index => $item) {
                    $item['customization'] = $this->persistOrderLogo(
                        $item['customization'],
                        (int) $order->id,
                        $createdPaths,
                        $index
                    );

                    OrderItem::create([
                        'order_id' => $order->id,
                        ...$item,
                    ]);
                }

                return $order->fresh(['items']);
            });
        } catch (\Throwable $e) {
            // The database transaction rolls back automatically. Remove any
            // permanent copies created before the error, but keep temp uploads.
            if ($createdPaths !== []) {
                Storage::disk('public')->delete($createdPaths);
            }
            throw $e;
        }

        $confirmationService = app(OrderConfirmationService::class);
        $confirmUrl = $confirmationService->confirmationUrl($result);

        try {
            $confirmationService->queue($result);
        } catch (\Throwable $e) {
            Log::error('Order confirmation email queue failed', [
                'order_id' => $result->id,
                'error' => $e->getMessage(),
            ]);
        }

        return response()->json([
            'order' => [
                'id' => $result->id,
                'status' => $result->status,
                'payment_status' => $result->payment_status,
                'currency' => $result->currency,
                'total_cents' => $result->total_cents,
                'guest_token' => $result->guest_token,
                'email_confirmed' => (bool) $result->email_confirmed_at,
            ],
            'confirm_url' => app()->environment('local')
                ? $confirmUrl
                : null,
        ], 201);
    }


    private function persistOrderLogo(
        ?string $customization,
        int $orderId,
        array &$createdPaths,
        int $itemIndex
    ): ?string {
        if ($customization === null || $customization === '') {
            return $customization;
        }

        $data = json_decode($customization, true);

        if (json_last_error() !== JSON_ERROR_NONE || !is_array($data)) {
            throw ValidationException::withMessages([
                "items.{$itemIndex}.customization" => ['Invalid customization JSON.'],
            ]);
        }

        // NFC cards use camelCase; review stands use snake_case.
        $pathKeys = [
            'backLogoPath' => 'backLogoUrl',
            'logo_path' => 'logo_url',
        ];

        foreach ($pathKeys as $pathKey => $urlKey) {
            if (!array_key_exists($pathKey, $data)) {
                continue;
            }

            $path = $data[$pathKey];

            if (
                !is_string($path) || $path === '' ||
                !preg_match('~^uploads/tmp/[a-zA-Z0-9_-]+\.(png|jpg|jpeg|webp)$~i', $path) ||
                !Storage::disk('public')->exists($path)
            ) {
                throw ValidationException::withMessages([
                    "items.{$itemIndex}.customization" => ['Uploaded logo was not found or is invalid.'],
                ]);
            }

            $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            $newPath = "orders/{$orderId}/logos/" . Str::uuid() . ".{$extension}";

            if (!Storage::disk('public')->copy($path, $newPath)) {
                throw new \RuntimeException('Could not save order logo.');
            }

            $createdPaths[] = $newPath;
            $data[$pathKey] = $newPath;
            $data[$urlKey] = url('/storage/' . $newPath);
        }

        // Do not trust a client-supplied URL without its uploaded file path.
        foreach ($pathKeys as $pathKey => $urlKey) {
            if (!array_key_exists($pathKey, $data)) {
                unset($data[$urlKey]);
            }
        }

        return json_encode(
            $data,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        );
    }

    public function confirm(Request $request)
    {
        $data = $request->validate([
            'order_id' => ['required', 'integer'],
            'token' => ['required', 'string'],
        ]);

        $order = Order::findOrFail($data['order_id']);

        if (
            ! $order->email_confirm_token ||
            ! hash_equals(
                $order->email_confirm_token,
                $data['token']
            )
        ) {
            return response()->json([
                'message' => 'Invalid token',
            ], 422);
        }

        $order->update([
            'email_confirmed_at' => now(),
            'email_confirm_token' => null,
        ]);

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
                ! $guestToken ||
                ! $order->guest_token ||
                ! hash_equals($order->guest_token, $guestToken)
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
