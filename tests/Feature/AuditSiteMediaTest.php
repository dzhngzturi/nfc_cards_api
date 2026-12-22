<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Profile;
use App\Models\SiteSection;
use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Contracts\Foundation\MaintenanceMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\CreatesOrderFixtures;
use Tests\TestCase;

class AuditSiteMediaTest extends TestCase
{
    use RefreshDatabase;
    use CreatesOrderFixtures;

    private FilesystemAdapter $disk;

    protected function setUp(): void
    {
        parent::setUp();

        $this->disk = Storage::fake('public');
    }

    private function file(string $folder = 'site-media/images', string $extension = 'webp', int $age = 31): string
    {
        $path = $folder . '/' . Str::uuid() . '.' . $extension;

        $this->writeFile($path, $age);

        return $path;
    }

    private function writeFile(string $path, int $age): void
    {
        $disk = $this->disk;
        $this->assertTrue($disk->put($path, 'media'));
        $this->assertTrue(touch($disk->path($path), now()->subDays($age)->timestamp));
        clearstatcache();
    }

    private function section(array $content, array $settings = [], bool $active = true): SiteSection
    {
        return SiteSection::create([
            'page_key' => 'home',
            'key' => 'section_' . Str::random(12),
            'title' => 'Test section',
            'type' => 'gallery',
            'content' => $content,
            'settings' => $settings,
            'position' => 0,
            'is_active' => $active,
        ]);
    }

    private function maintenance(bool $active): void
    {
        $this->mock(MaintenanceMode::class, function ($mock) use ($active): void {
            $mock->shouldReceive('active')->andReturn($active);
        });
    }

    public function test_audit_reports_old_unused_media_without_deletion(): void
    {
        $image = $this->file();
        $video = $this->file('site-media/videos', 'mp4');
        $recent = $this->file(age: 1);

        $this->artisan('media:audit-site-media')
            ->expectsOutput($image)
            ->expectsOutput($video)
            ->expectsOutput('Candidates: 2')
            ->expectsOutput('Total bytes: 10')
            ->expectsOutput('Read-only audit. No files deleted.')
            ->assertSuccessful();

        $this->disk->assertExists([$image, $video, $recent]);
    }

    public function test_references_in_active_inactive_and_trashed_sections_are_protected(): void
    {
        $active = $this->file();
        $inactive = $this->file();
        $trashed = $this->file('site-media/videos', 'webm');
        $settings = $this->file();
        $unused = $this->file();

        $this->section(['items' => [['image' => '/storage/' . $active]]]);
        $this->section(['image' => 'https://old.example.test/storage/' . $inactive . '?v=2'], [], false);
        $this->section(['video' => $trashed])->delete();
        $this->section(['heading' => 'Example'], ['background' => 'url(/storage/' . $settings . ')']);
        // The same photo may be used in several separate sections.
        $this->section(['image' => '/storage/' . $active]);

        $this->artisan('media:audit-site-media')
            ->expectsOutput($unused)
            ->expectsOutput('Candidates: 1')
            ->assertSuccessful();

        $this->disk->assertExists([$active, $inactive, $trashed, $settings, $unused]);
    }

    public function test_catalog_profiles_settings_and_order_snapshots_are_protected(): void
    {
        $category = $this->file();
        $variantImage = $this->file();
        $variantMeta = $this->file();
        $snapshot = $this->file();
        $profile = $this->file();
        $setting = $this->file();

        Category::create([
            'name' => 'Category',
            'slug' => 'test-category',
            'image_url' => '/storage/' . $category,
        ]);

        $variant = $this->createVariant();
        $variant->update([
            'images' => ['front' => '/storage/' . $variantImage],
            'meta' => ['background' => 'https://example.test/storage/' . $variantMeta],
        ]);

        $order = Order::create([
            'customer_name' => 'Test Customer',
            'customer_email' => 'customer@example.com',
            'total_cents' => 2500,
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $variant->product_id,
            'product_variant_id' => $variant->id,
            'image_front' => '/storage/' . $snapshot,
            'quantity' => 1,
            'unit_price_cents' => 2500,
            'line_total_cents' => 2500,
        ]);

        $user = User::factory()->create();

        Profile::query()
            ->where('user_id', $user->id)
            ->firstOrFail()
            ->update([
                'avatar_url' => '/storage/' . $profile,
            ]);

        SiteSetting::create([
            'key' => 'test_media',
            'value' => ['image' => rawurlencode('/storage/' . $setting)],
        ]);

        $this->artisan('media:audit-site-media')
            ->expectsOutput('Candidates: 0')
            ->assertSuccessful();

        $this->disk->assertExists([$category, $variantImage, $variantMeta, $snapshot, $profile, $setting]);
    }

    public function test_unknown_folders_and_manually_named_files_are_not_candidates(): void
    {
        $product = $this->file('products');
        $temporary = $this->file('uploads/tmp');
        $nested = $this->file('site-media/images/nested');
        $unknown = 'site-media/images/manual.webp';
        $wrongExtension = $this->file('site-media/images', 'mp4');

        $this->writeFile($unknown, 40);

        $this->artisan('media:audit-site-media')
            ->expectsOutput('Candidates: 0')
            ->assertSuccessful();

        $this->disk->assertExists([$product, $temporary, $nested, $unknown, $wrongExtension]);
    }

    public function test_deletion_is_refused_outside_maintenance_mode(): void
    {
        $this->maintenance(false);
        $path = $this->file();

        $this->artisan('media:audit-site-media', ['--delete' => $path])
            ->expectsOutput('Deletion requires maintenance mode.')
            ->assertFailed();

        $this->disk->assertExists($path);
    }

    public function test_only_one_confirmed_candidate_is_deleted(): void
    {
        $this->maintenance(true);
        $path = $this->file();
        $other = $this->file();

        $this->artisan('media:audit-site-media', ['--delete' => $path])
            ->expectsConfirmation('Delete ' . $path . '?', 'yes')
            ->expectsOutput('Deleted: ' . $path)
            ->assertSuccessful();

        $this->disk->assertMissing($path);
        $this->disk->assertExists($other);
    }

    public function test_deletion_does_not_remove_referenced_or_recent_files(): void
    {
        $this->maintenance(true);
        $used = $this->file();
        $recent = $this->file(age: 1);

        $this->section(['image' => '/storage/' . $used])->delete();

        foreach ([$used, $recent] as $path) {
            $this->artisan('media:audit-site-media', ['--delete' => $path])
                ->expectsOutput('The selected file is not an eligible unused CMS media candidate.')
                ->assertFailed();

            $this->disk->assertExists($path);
        }
    }

    public function test_declining_confirmation_preserves_candidate(): void
    {
        $this->maintenance(true);
        $path = $this->file();

        $this->artisan('media:audit-site-media', ['--delete' => $path])
            ->expectsConfirmation('Delete ' . $path . '?', 'no')
            ->expectsOutput('No file deleted.')
            ->assertSuccessful();

        $this->disk->assertExists($path);
    }
}
