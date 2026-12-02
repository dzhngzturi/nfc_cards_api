<?php

namespace Tests\Feature;

use App\Models\SiteSection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminSiteSectionsTest extends TestCase
{
    use RefreshDatabase;

    protected function loginAsAdmin(): void
    {
        $admin = User::factory()->create([
            'role' => 'super_admin',
        ]);

        Sanctum::actingAs($admin);
    }

    protected function createSection(
        string $key = 'test_section',
        int $position = 0
    ): SiteSection {
        return SiteSection::create([
            'page_key' => 'home',
            'key' => $key,
            'title' => 'Test Section',
            'type' => 'cards',
            'content' => ['heading' => 'Test'],
            'settings' => [],
            'position' => $position,
            'is_active' => true,
        ]);
    }

    public function test_guest_cannot_access_admin_sections(): void
    {
        $this->getJson('/api/admin/site/sections')
            ->assertUnauthorized();
    }

    public function test_admin_can_create_section(): void
    {
        $this->loginAsAdmin();

        $this->postJson('/api/admin/site/sections?page_key=home', [
            'key' => 'new_section',
            'title' => 'New Section',
            'type' => 'cards',
            'content' => ['heading' => 'Hello'],
            'settings' => [],
        ])->assertCreated();

        $this->assertDatabaseHas('site_sections', [
            'page_key' => 'home',
            'key' => 'new_section',
        ]);
    }

    public function test_admin_can_update_section(): void
    {
        $this->loginAsAdmin();
        $section = $this->createSection();

        $this->putJson(
            "/api/admin/site/sections/{$section->id}?page_key=home",
            ['title' => 'Updated Title']
        )->assertOk();

        $this->assertDatabaseHas('site_sections', [
            'id' => $section->id,
            'title' => 'Updated Title',
        ]);
    }

    public function test_admin_can_duplicate_section(): void
    {
        $this->loginAsAdmin();
        $section = $this->createSection();

        $this->postJson(
            "/api/admin/site/sections/{$section->id}/duplicate?page_key=home"
        )->assertCreated();

        $this->assertDatabaseCount('site_sections', 2);
    }

    public function test_admin_can_reorder_sections(): void
    {
        $this->loginAsAdmin();

        $first = $this->createSection('first', 0);
        $second = $this->createSection('second', 1);

        $this->postJson(
            '/api/admin/site/sections/reorder?page_key=home',
            ['ids' => [$second->id, $first->id]]
        )->assertOk();

        $this->assertDatabaseHas('site_sections', [
            'id' => $second->id,
            'position' => 0,
        ]);

        $this->assertDatabaseHas('site_sections', [
            'id' => $first->id,
            'position' => 1,
        ]);
    }

    public function test_admin_can_delete_and_restore_section(): void
    {
        $this->loginAsAdmin();
        $section = $this->createSection();

        $this->deleteJson(
            "/api/admin/site/sections/{$section->id}?page_key=home"
        )->assertOk();

        $this->assertSoftDeleted('site_sections', [
            'id' => $section->id,
        ]);

        $this->postJson(
            "/api/admin/site/sections/{$section->id}/restore?page_key=home"
        )->assertOk();

        $this->assertDatabaseHas('site_sections', [
            'id' => $section->id,
            'deleted_at' => null,
        ]);
    }

    public function test_duplicate_key_on_same_page_is_rejected(): void
    {
        $this->loginAsAdmin();
        $this->createSection('duplicate_key');

        $this->postJson('/api/admin/site/sections?page_key=home', [
            'key' => 'duplicate_key',
            'title' => 'Duplicate',
            'type' => 'cards',
            'content' => [],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('key');
    }

    public function test_same_key_on_different_pages_is_allowed(): void
    {
        $this->loginAsAdmin();
        $this->createSection('shared_key');

        $this->postJson(
            '/api/admin/site/sections?page_key=qr-menu',
            [
                'key' => 'shared_key',
                'title' => 'Another Page',
                'type' => 'cards',
                'content' => [
                    'heading' => 'Test heading',
                ],
            ]
        )->assertCreated();
    }


    public function test_regular_user_cannot_access_admin_sections(): void
    {
        $user = User::factory()->create([
            'role' => 'user',
        ]);

        Sanctum::actingAs($user);

        $this->getJson('/api/admin/site/sections')
            ->assertForbidden();
    }

    public function test_admin_cannot_update_section_from_another_page(): void
    {
        $this->loginAsAdmin();

        $section = $this->createSection();

        $this->putJson(
            "/api/admin/site/sections/{$section->id}?page_key=qr-menu",
            ['title' => 'Wrong Page']
        )->assertNotFound();

        $this->assertDatabaseHas('site_sections', [
            'id' => $section->id,
            'title' => 'Test Section',
            'page_key' => 'home',
        ]);
    }
}
