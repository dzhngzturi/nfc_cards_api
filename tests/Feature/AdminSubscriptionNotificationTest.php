<?php

namespace Tests\Feature;

use App\Models\Profile;
use App\Models\Subscription;
use App\Models\SubscriptionNotification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminSubscriptionNotificationTest extends TestCase
{
    use RefreshDatabase;

    private const BASE_URL = '/api/admin/subscription-notifications';

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-24 12:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function admin(): User
    {
        return User::factory()->create([
            'role' => 'super_admin',
        ]);
    }

    private function actingAsAdmin(): User
    {
        $admin = $this->admin();

        Sanctum::actingAs($admin);

        return $admin;
    }

    private function profile(): Profile
    {
        return User::factory()
            ->create()
            ->profile()
            ->firstOrFail();
    }

    private function createNotification(
        array $attributes = []
    ): SubscriptionNotification {
        $profile = $this->profile();

        $subscription = Subscription::create([
            'profile_id' => $profile->id,
            'plan' => 'included_year',
            'status' => 'active',
            'starts_at' => now()->subMonths(11),
            'ends_at' => now()->addDays(30),
        ]);

        return SubscriptionNotification::create(array_merge([
            'profile_id' => $profile->id,
            'subscription_id' => $subscription->id,
            'days_before' => 30,
            'channel' => 'admin',
            'status' => 'pending',
            'scheduled_for' => now()->subMinute(),
        ], $attributes));
    }

    public function test_guest_cannot_access_notifications(): void
    {
        $notification = $this->createNotification();

        $this->getJson(self::BASE_URL)
            ->assertUnauthorized();

        $this->getJson(self::BASE_URL . '/unread-count')
            ->assertUnauthorized();

        $this->patchJson(self::BASE_URL . '/read-all')
            ->assertUnauthorized();

        $this->patchJson(
            self::BASE_URL . "/{$notification->id}/read"
        )->assertUnauthorized();
    }

    public function test_regular_user_cannot_access_notifications(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $notification = $this->createNotification();

        $this->getJson(self::BASE_URL)
            ->assertForbidden();

        $this->getJson(self::BASE_URL . '/unread-count')
            ->assertForbidden();

        $this->patchJson(self::BASE_URL . '/read-all')
            ->assertForbidden();

        $this->patchJson(
            self::BASE_URL . "/{$notification->id}/read"
        )->assertForbidden();
    }

    public function test_admin_can_list_notifications(): void
    {
        $this->actingAsAdmin();

        $notification = $this->createNotification();

        $this->getJson(self::BASE_URL)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $notification->id)
            ->assertJsonPath('data.0.channel', 'admin')
            ->assertJsonPath('data.0.days_before', 30)
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'profile_id',
                        'subscription_id',
                        'days_before',
                        'channel',
                        'status',
                        'scheduled_for',
                        'read_at',
                        'read_by',
                        'profile',
                        'subscription',
                    ],
                ],
                'current_page',
                'last_page',
                'total',
            ]);
    }

    public function test_email_notifications_are_not_listed(): void
    {
        $this->actingAsAdmin();

        $adminNotification = $this->createNotification();

        $emailNotification = $this->createNotification([
            'channel' => 'email',
        ]);

        $this->getJson(self::BASE_URL)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $adminNotification->id)
            ->assertJsonPath('data.0.channel', 'admin')
            ->assertJsonMissingExact([
                'id' => $emailNotification->id,
                'channel' => 'email',
            ]);
    }


    public function test_future_and_cancelled_notifications_are_not_listed(): void
    {
        $this->actingAsAdmin();

        $visible = $this->createNotification();

        $this->createNotification([
            'scheduled_for' => now()->addDay(),
        ]);

        $this->createNotification([
            'status' => 'cancelled',
        ]);

        $this->getJson(self::BASE_URL)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $visible->id);
    }

    public function test_unread_count_is_correct(): void
    {
        $admin = $this->actingAsAdmin();

        $this->createNotification();
        $this->createNotification();

        $this->createNotification([
            'read_at' => now(),
            'read_by' => $admin->id,
        ]);

        $this->createNotification([
            'channel' => 'email',
        ]);

        $this->createNotification([
            'status' => 'cancelled',
        ]);

        $this->createNotification([
            'scheduled_for' => now()->addDay(),
        ]);

        $this->getJson(self::BASE_URL . '/unread-count')
            ->assertOk()
            ->assertJsonPath('unread_count', 2);
    }

    public function test_admin_can_filter_unread_notifications(): void
    {
        $admin = $this->actingAsAdmin();

        $unread = $this->createNotification();

        $this->createNotification([
            'read_at' => now(),
            'read_by' => $admin->id,
        ]);

        $this->getJson(self::BASE_URL . '?unread_only=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $unread->id);
    }

    public function test_admin_can_mark_notification_as_read(): void
    {
        $admin = $this->actingAsAdmin();

        $notification = $this->createNotification();

        $this->patchJson(
            self::BASE_URL . "/{$notification->id}/read"
        )->assertOk();

        $notification->refresh();

        $this->assertNotNull($notification->read_at);
        $this->assertSame($admin->id, $notification->read_by);

        $this->assertSame('pending', $notification->status);

        $this->getJson(self::BASE_URL . '/unread-count')
            ->assertOk()
            ->assertJsonPath('unread_count', 0);
    }

    public function test_marking_again_preserves_original_read_information(): void
    {
        $firstAdmin = $this->actingAsAdmin();

        $notification = $this->createNotification();

        $this->patchJson(
            self::BASE_URL . "/{$notification->id}/read"
        )->assertOk();

        $notification->refresh();

        $originalReadAt = $notification->read_at->copy();

        Carbon::setTestNow(now()->addMinutes(10));

        $secondAdmin = $this->admin();

        Sanctum::actingAs($secondAdmin);

        $this->patchJson(
            self::BASE_URL . "/{$notification->id}/read"
        )->assertOk();

        $notification->refresh();

        $this->assertTrue(
            $originalReadAt->equalTo($notification->read_at)
        );

        $this->assertSame(
            $firstAdmin->id,
            $notification->read_by
        );
    }

    public function test_admin_can_mark_all_notifications_as_read(): void
    {
        $admin = $this->actingAsAdmin();

        $first = $this->createNotification();
        $second = $this->createNotification();

        $email = $this->createNotification([
            'channel' => 'email',
        ]);

        $future = $this->createNotification([
            'scheduled_for' => now()->addDay(),
        ]);

        $cancelled = $this->createNotification([
            'status' => 'cancelled',
        ]);

        $alreadyRead = $this->createNotification([
            'read_at' => now()->subHour(),
            'read_by' => $admin->id,
        ]);

        $originalReadAt = $alreadyRead->read_at->copy();

        $this->patchJson(self::BASE_URL . '/read-all')
            ->assertOk()
            ->assertJsonPath('updated_count', 2);

        foreach ([$first, $second] as $notification) {
            $notification->refresh();

            $this->assertNotNull($notification->read_at);

            $this->assertSame(
                $admin->id,
                $notification->read_by
            );
        }

        $this->assertNull($email->fresh()->read_at);
        $this->assertNull($future->fresh()->read_at);
        $this->assertNull($cancelled->fresh()->read_at);

        $this->assertTrue(
            $originalReadAt->equalTo(
                $alreadyRead->fresh()->read_at
            )
        );

        $this->getJson(self::BASE_URL . '/unread-count')
            ->assertOk()
            ->assertJsonPath('unread_count', 0);

        $this->patchJson(self::BASE_URL . '/read-all')
            ->assertOk()
            ->assertJsonPath('updated_count', 0);
    }

    public function test_admin_cannot_mark_email_notification_as_read(): void
    {
        $this->actingAsAdmin();

        $notification = $this->createNotification([
            'channel' => 'email',
        ]);

        $this->patchJson(
            self::BASE_URL . "/{$notification->id}/read"
        )->assertNotFound();

        $this->assertNull($notification->fresh()->read_at);
    }

    public function test_admin_cannot_mark_future_or_cancelled_notifications_as_read(): void
    {
        $this->actingAsAdmin();

        $future = $this->createNotification([
            'scheduled_for' => now()->addDay(),
        ]);

        $cancelled = $this->createNotification([
            'status' => 'cancelled',
        ]);

        foreach ([$future, $cancelled] as $notification) {
            $this->patchJson(
                self::BASE_URL . "/{$notification->id}/read"
            )->assertNotFound();

            $this->assertNull(
                $notification->fresh()->read_at
            );
        }
    }

    public function test_nonexistent_notification_returns_not_found(): void
    {
        $this->actingAsAdmin();

        $this->patchJson(
            self::BASE_URL . '/999999/read'
        )->assertNotFound();
    }

    public function test_notifications_are_paginated(): void
    {
        $this->actingAsAdmin();

        for ($i = 0; $i < 5; $i++) {
            $this->createNotification();
        }

        $this->getJson(self::BASE_URL . '?per_page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('total', 5)
            ->assertJsonPath('last_page', 3);
    }

    public function test_invalid_filter_parameters_are_rejected(): void
    {
        $this->actingAsAdmin();

        $this->getJson(
            self::BASE_URL . '?per_page=101&unread_only=invalid'
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'per_page',
                'unread_only',
            ]);
    }
}
