<?php

namespace App\Services\Orders;

class OrderRequestFingerprint
{
    public function generate(array $data, ?int $userId = null): string
    {
        $payload = [
            'user_id' => $userId,
            'customer_name' => $data['customer_name'],
            'customer_email' => $data['customer_email'],
            'customer_phone' => $data['customer_phone'],
            'shipping_address' => $data['shipping_address'],
            'currency' => $data['currency'] ?? 'EUR',
            'payment_method' => $data['payment_method'],

            'items' => array_map(
                fn(array $item): array => [
                    'product_id' => isset($item['product_id'])
                        ? (int) $item['product_id']
                        : null,

                    'product_variant_id' => isset($item['product_variant_id'])
                        ? (int) $item['product_variant_id']
                        : null,

                    'quantity' => (int) $item['quantity'],

                    'customization' => $item['customization'] ?? null,
                ],
                $data['items']
            ),
        ];

        return hash(
            'sha256',
            json_encode(
                $payload,
                JSON_THROW_ON_ERROR |
                    JSON_UNESCAPED_UNICODE |
                    JSON_UNESCAPED_SLASHES
            )
        );
    }
}
