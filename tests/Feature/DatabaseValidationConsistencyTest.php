<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\Support\CreatesOrderFixtures;
use Tests\TestCase;

class DatabaseValidationConsistencyTest extends TestCase
{
    use RefreshDatabase;
    use CreatesOrderFixtures;

    public function test_order_accepts_shipping_address_of_500_characters(): void
    {
        Mail::fake();

        $data = $this->orderData($this->createVariant()->id);
        $data['shipping_address'] = str_repeat('а', 500);

        $response = $this->postJson('/api/orders', $data)
            ->assertCreated();

        $this->assertDatabaseHas('orders', [
            'id' => $response->json('order.id'),
            'shipping_address' => $data['shipping_address'],
        ]);
    }

    public function test_order_rejects_shipping_address_over_500_characters(): void
    {
        Mail::fake();

        $data = $this->orderData($this->createVariant()->id);
        $data['shipping_address'] = str_repeat('а', 501);

        $this->postJson('/api/orders', $data)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('shipping_address');

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_category_accepts_long_image_url_on_create_and_update(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'super_admin']));

        $prefix = 'https://example.com/';
        $url = $prefix . str_repeat('a', 2048 - strlen($prefix));

        $response = $this->postJson('/api/admin/categories', [
            'name' => 'Long image URL category',
            'image_url' => $url,
        ])
            ->assertCreated()
            ->assertJsonPath('image_url', $url);

        $id = $response->json('id');

        $this->assertDatabaseHas('categories', [
            'id' => $id,
            'image_url' => $url,
        ]);

        $newUrl = $prefix . str_repeat('b', 2048 - strlen($prefix));

        $this->patchJson("/api/admin/categories/{$id}", [
            'image_url' => $newUrl,
        ])
            ->assertOk()
            ->assertJsonPath('image_url', $newUrl);

        $this->assertDatabaseHas('categories', [
            'id' => $id,
            'image_url' => $newUrl,
        ]);

        $this->patchJson("/api/admin/categories/{$id}", [
            'image_url' => null,
        ])
            ->assertOk()
            ->assertJsonPath('image_url', null);
    }

    public function test_category_rejects_image_url_over_2048_characters(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'super_admin']));

        $prefix = 'https://example.com/';
        $url = $prefix . str_repeat('a', 2049 - strlen($prefix));

        $this->postJson('/api/admin/categories', [
            'name' => 'Invalid image URL category',
            'image_url' => $url,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('image_url');

        $this->assertDatabaseCount('categories', 0);

        $category = Category::create([
            'name' => 'Existing category',
            'slug' => 'existing-category',
            'image_url' => 'https://example.com/old.webp',
        ]);

        $this->patchJson("/api/admin/categories/{$category->id}", [
            'image_url' => $url,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('image_url');

        $this->assertDatabaseHas('categories', [
            'id' => $category->id,
            'image_url' => 'https://example.com/old.webp',
        ]);
    }

    public function test_profile_rejects_null_for_non_nullable_fields(): void
    {
        $user = User::factory()->create(['name' => 'Original Name']);
        Sanctum::actingAs($user);

        $this->putJson('/api/profile', [
            'full_name' => null,
            'mode' => null,
            'is_public' => null,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['full_name', 'mode', 'is_public']);

        $this->assertDatabaseHas('profiles', [
            'user_id' => $user->id,
            'full_name' => 'Original Name',
            'mode' => 'standard',
            'is_public' => true,
        ]);
    }

    public function test_profile_partial_update_and_false_visibility_still_work(): void
    {
        $user = User::factory()->create(['name' => 'Original Name']);
        Sanctum::actingAs($user);

        $this->putJson('/api/profile', [
            'company' => 'TURITECH',
            'mode' => 'exchange',
            'is_public' => false,
        ])
            ->assertOk()
            ->assertJsonPath('full_name', 'Original Name')
            ->assertJsonPath('mode', 'exchange')
            ->assertJsonPath('is_public', false);

        $this->putJson('/api/profile', [
            'company' => null,
        ])
            ->assertOk()
            ->assertJsonPath('full_name', 'Original Name')
            ->assertJsonPath('mode', 'exchange')
            ->assertJsonPath('is_public', false)
            ->assertJsonPath('company', null);

        $this->assertDatabaseHas('profiles', [
            'user_id' => $user->id,
            'full_name' => 'Original Name',
            'mode' => 'exchange',
            'is_public' => false,
            'company' => null,
        ]);
    }
}
