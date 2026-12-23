<?php

namespace Tests\Integration;

use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Support\CreatesOrderFixtures;

class MariaDbReorderValidationTest extends IntegrationTestCase
{
    use CreatesOrderFixtures;

    public function test_scoped_reorder_checks_membership_and_writes_on_mariadb(): void
    {
        DB::beginTransaction();

        try {
            $first = $this->createVariant();
            $first->update(['sort_order' => 7]);
            $second = ProductVariant::create([
                'product_id' => $first->product_id,
                'slug' => 'reorder-inactive-variant',
                'name' => 'Inactive variant',
                'price_cents' => 2500,
                'sort_order' => 9,
                'is_active' => false,
            ]);
            $other = $this->createVariant();
            $other->update(['sort_order' => 15]);

            Sanctum::actingAs(User::factory()->create(['role' => 'super_admin']));
            $url = "/api/admin/products/{$first->product_id}/variants/reorder";

            foreach ([[$first->id], [$first->id, $other->id]] as $ids) {
                $this->postJson($url, ['ids' => $ids])
                    ->assertUnprocessable()
                    ->assertJsonValidationErrors('ids');

                $this->assertDatabaseHas('product_variants', ['id' => $first->id, 'sort_order' => 7]);
                $this->assertDatabaseHas('product_variants', ['id' => $second->id, 'sort_order' => 9]);
                $this->assertDatabaseHas('product_variants', ['id' => $other->id, 'sort_order' => 15]);
            }

            $this->postJson($url, ['ids' => [$second->id, $first->id]])
                ->assertOk();

            $this->assertDatabaseHas('product_variants', ['id' => $second->id, 'sort_order' => 0, 'is_active' => false]);
            $this->assertDatabaseHas('product_variants', ['id' => $first->id, 'sort_order' => 1]);
            $this->assertDatabaseHas('product_variants', ['id' => $other->id, 'sort_order' => 15]);
        } finally {
            DB::rollBack();
        }
    }
}
