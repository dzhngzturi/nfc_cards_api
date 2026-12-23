<?php

namespace Tests\Integration;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Support\CreatesOrderFixtures;

class MariaDbCatalogMediaValidationTest extends IntegrationTestCase
{
    use CreatesOrderFixtures;

    public function test_image_reference_boundary_survives_checkout_on_mariadb(): void
    {
        DB::beginTransaction();

        try {
            Mail::fake();
            $variant = $this->createVariant();

            $url = 'https://example.com/' . str_repeat('a', 2048 - strlen('https://example.com/'));

            /** @var User $admin */
            $admin = User::factory()->create(['role' => 'super_admin']);
            $this->actingAs($admin, 'sanctum');

            $this->patchJson("/api/admin/products/{$variant->product_id}/variants/{$variant->id}", [
                'images' => ['front' => $url],
            ])->assertOk()->assertJsonPath('images.front', $url);

            $this->patchJson("/api/admin/products/{$variant->product_id}/variants/{$variant->id}", [
                'images' => ['front' => $url . 'a'],
            ])->assertUnprocessable()->assertJsonValidationErrors('images.front');

            $this->assertSame($url, $variant->fresh()->images['front']);

            $response = $this->postJson('/api/orders', $this->orderData($variant->id))
                ->assertCreated();

            $this->assertDatabaseHas('order_items', [
                'order_id' => $response->json('order.id'),
                'image_front' => $url,
            ]);
        } finally {
            DB::rollBack();
        }
    }
}
