<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\TemporaryUpload;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CreatesOrderFixtures;
use Tests\TestCase;

class OrderCustomizationValidationTest extends TestCase
{
    use RefreshDatabase;
    use CreatesOrderFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Mail::fake();
    }

    private function uploadLogo(): array
    {
        return $this->postJson('/api/public/product-logo-upload', [
            'file' => UploadedFile::fake()->image('logo.png'),
        ])->assertCreated()->json();
    }

    private function reviewOrderData(): array
    {
        $product = Product::create([
            'name' => 'Google Reviews NFC stand',
            'slug' => 'review-stand',
            'description' => 'NFC product',
            'price_cents' => 2000,
            'type' => 'single_card',
            'is_active' => true,
        ]);

        return [
            'customer_name' => 'Test Customer',
            'customer_email' => 'customer@example.com',
            'customer_phone' => '0888123456',
            'shipping_address' => 'Sofia, Bulgaria',
            'currency' => 'EUR',
            'payment_method' => 'cash_on_delivery',
            'items' => [[
                'product_id' => $product->id,
                'quantity' => 1,
            ]],
        ];
    }

    private function storedCustomization(array $data, string $customization): array
    {
        $data['items'][0]['customization'] = $customization;

        $response = $this->postJson('/api/orders', $data)
            ->assertCreated();

        $order = Order::findOrFail($response->json('order.id'));

        return json_decode(
            $order->items()->firstOrFail()->customization,
            true,
            512,
            JSON_THROW_ON_ERROR
        );
    }

    public static function invalidCustomizations(): array
    {
        return [
            'malformed JSON' => ['{"personName":'],
            'JSON list' => ['[{"personName":"Ivan"}]'],
            'empty JSON list' => ['[]'],
            'JSON string' => ['"Ivan"'],
            'JSON null' => ['null'],
            'JSON boolean' => ['true'],
            'unknown field' => ['{"price_cents":0}'],
            'nested name' => ['{"personName":{"name":"Ivan"}}'],
            'numeric company' => ['{"companyName":123}'],
            'null name' => ['{"personName":null}'],
            'oversized name' => [json_encode([
                'personName' => str_repeat('а', 256),
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)],
            'name font below minimum' => ['{"fontSizeName":9}'],
            'name font above maximum' => ['{"fontSizeName":39}'],
            'company font above maximum' => ['{"fontSizeCompany":35}'],
            'fractional font size' => ['{"fontSizeName":22.5}'],
            'string font size' => ['{"fontSizeName":"22"}'],
            'invalid color' => ['{"fontColor":"red"}'],
            'unsafe review protocol' => ['{"business_name":"TURITECH","destination_url":"javascript:alert(1)"}'],
            'malformed review URL' => ['{"business_name":"TURITECH","destination_url":"https://"}'],
            'review missing URL' => ['{"business_name":"TURITECH"}'],
            'review missing name' => ['{"destination_url":"https://example.com/reviews"}'],
            'review empty name' => ['{"business_name":"   ","destination_url":"https://example.com/reviews"}'],
            'orphan logo URL' => ['{"logo_url":"https://example.com/logo.webp"}'],
            'orphan upload token' => [json_encode([
                'backLogoUploadToken' => str_repeat('a', 64),
            ], JSON_THROW_ON_ERROR)],
            'logo path traversal' => [json_encode([
                'backLogoPath' => 'uploads/tmp/../logo.webp',
                'backLogoUploadToken' => str_repeat('a', 64),
            ], JSON_THROW_ON_ERROR)],
            'malformed logo token' => ['{"logo_path":"uploads/tmp/logo.webp","logo_upload_token":"invalid"}'],
        ];
    }

    #[DataProvider('invalidCustomizations')]
    public function test_invalid_customization_is_rejected(string $customization): void
    {
        $data = $this->orderData($this->createVariant()->id);
        $data['items'][0]['customization'] = $customization;

        $this->postJson('/api/orders', $data)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items.0.customization');

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('order_items', 0);
        $this->assertSame([], Storage::disk('public')->allFiles('orders'));
    }

    public function test_nfc_card_accepts_optional_empty_text_and_font_boundaries(): void
    {
        $customization = [
            'personName' => '',
            'companyName' => 'Туритек',
            'fontSizeName' => 10,
            'fontSizeCompany' => 34,
            'fontColor' => 'white',
        ];

        $stored = $this->storedCustomization(
            $this->orderData($this->createVariant()->id),
            json_encode($customization, JSON_THROW_ON_ERROR)
        );

        $this->assertSame($customization, $stored);
    }

    public function test_nfc_card_accepts_valid_logo_and_strips_upload_metadata(): void
    {
        $upload = $this->uploadLogo();

        $stored = $this->storedCustomization(
            $this->orderData($this->createVariant()->id),
            json_encode([
                'personName' => 'Иван Иванов',
                'companyName' => '',
                'fontSizeName' => 38,
                'fontSizeCompany' => 10,
                'fontColor' => 'black',
                'backLogoPath' => $upload['path'],
                'backLogoUrl' => 'https://old.example.test/logo.webp',
                'backLogoUploadToken' => $upload['upload_token'],
                'backLogoExpiresAt' => $upload['expires_at'],
            ], JSON_THROW_ON_ERROR)
        );

        $this->assertSame('Иван Иванов', $stored['personName']);
        $this->assertSame(38, $stored['fontSizeName']);
        $this->assertSame('black', $stored['fontColor']);
        $this->assertStringStartsWith('orders/', $stored['backLogoPath']);
        $this->assertSame('/storage/' . $stored['backLogoPath'], $stored['backLogoUrl']);
        $this->assertArrayNotHasKey('backLogoUploadToken', $stored);
        $this->assertArrayNotHasKey('backLogoExpiresAt', $stored);
        $this->assertTrue(Storage::disk('public')->exists($stored['backLogoPath']));
    }

    public function test_review_product_accepts_valid_destination_without_logo(): void
    {
        $customization = [
            'business_name' => 'Туритек',
            'destination_url' => 'https://example.com/reviews?place=123',
        ];

        $stored = $this->storedCustomization(
            $this->reviewOrderData(),
            json_encode($customization, JSON_THROW_ON_ERROR)
        );

        $this->assertSame($customization, $stored);
    }

    public function test_review_product_accepts_valid_logo_and_strips_upload_metadata(): void
    {
        $upload = $this->uploadLogo();

        $stored = $this->storedCustomization(
            $this->reviewOrderData(),
            json_encode([
                'business_name' => 'TURITECH',
                'destination_url' => 'https://example.com/reviews',
                'logo_path' => $upload['path'],
                'logo_url' => $upload['url'],
                'logo_upload_token' => $upload['upload_token'],
                'logo_expires_at' => $upload['expires_at'],
            ], JSON_THROW_ON_ERROR)
        );

        $this->assertSame('TURITECH', $stored['business_name']);
        $this->assertSame('https://example.com/reviews', $stored['destination_url']);
        $this->assertStringStartsWith('orders/', $stored['logo_path']);
        $this->assertSame('/storage/' . $stored['logo_path'], $stored['logo_url']);
        $this->assertArrayNotHasKey('logo_upload_token', $stored);
        $this->assertArrayNotHasKey('logo_expires_at', $stored);
        $this->assertTrue(Storage::disk('public')->exists($stored['logo_path']));
    }

    public function test_empty_object_is_preserved_as_a_json_object(): void
    {
        $data = $this->orderData($this->createVariant()->id);
        $data['items'][0]['customization'] = '{}';

        $this->postJson('/api/orders', $data)->assertCreated();

        $this->assertSame(
            '{}',
            Order::firstOrFail()->items()->firstOrFail()->customization
        );
    }

    public function test_client_expiry_cannot_make_an_expired_upload_valid(): void
    {
        $upload = $this->uploadLogo();

        TemporaryUpload::query()->where('path', $upload['path'])->update([
            'expires_at' => now()->subMinute(),
        ]);

        $data = $this->orderData($this->createVariant()->id);
        $data['items'][0]['customization'] = json_encode([
            'backLogoPath' => $upload['path'],
            'backLogoUploadToken' => $upload['upload_token'],
            'backLogoExpiresAt' => now()->addYear()->toISOString(),
        ], JSON_THROW_ON_ERROR);

        $this->postJson('/api/orders', $data)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items.0.customization');

        $this->assertDatabaseCount('orders', 0);
        $this->assertSame([], Storage::disk('public')->allFiles('orders'));
    }

    public function test_invalid_second_item_rolls_back_order_and_uploaded_logo(): void
    {
        $upload = $this->uploadLogo();

        $data = $this->orderData($this->createVariant()->id);
        $data['items'][0]['customization'] = json_encode([
            'backLogoPath' => $upload['path'],
            'backLogoUploadToken' => $upload['upload_token'],
        ], JSON_THROW_ON_ERROR);

        $second = $data['items'][0];
        $second['customization'] = '{"fontSizeName":1000}';
        $data['items'][] = $second;

        $this->postJson('/api/orders', $data)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items.1.customization');

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('order_items', 0);
        $this->assertDatabaseHas('temporary_uploads', [
            'path' => $upload['path'],
            'order_id' => null,
            'consumed_at' => null,
        ]);
        $this->assertSame([], Storage::disk('public')->allFiles('orders'));
        $this->assertTrue(Storage::disk('public')->exists($upload['path']));
    }
}
