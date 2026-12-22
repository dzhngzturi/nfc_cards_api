<?php

namespace Tests\Feature;

use App\Mail\ConfirmOrderMail;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminOrderTest extends TestCase
{
    use RefreshDatabase;

    private function createOrder(array $attributes = []): Order
    {
        return Order::create(array_merge([
            'status' => 'pending',
            'payment_provider' => 'cash_on_delivery',
            'currency' => 'EUR',
            'subtotal_cents' => 2500,
            'shipping_cents' => 0,
            'discount_cents' => 0,
            'total_cents' => 2500,
            'customer_name' => 'Test Customer',
            'customer_email' => 'customer@example.com',
            'customer_phone' => '0888123456',
            'shipping_address' => 'Sofia, Bulgaria',
            'email_confirm_token' => Str::random(48),
            'email_confirmed_at' => null,
        ], $attributes));
    }

    private function actingAsAdmin(): void
    {
        /** @var \App\Models\User $admin */
        $admin = User::factory()->create([
            'role' => 'super_admin',
        ]);

        $this->actingAs($admin, 'sanctum');
    }

    public function test_guest_cannot_access_admin_orders(): void
    {
        $this->getJson('/api/admin/orders')
            ->assertUnauthorized();
    }

    public function test_regular_user_cannot_access_admin_orders(): void
    {
        /** @var \App\Models\User $user */
        $user = User::factory()->create([
            'role' => 'user',
        ]);

        $this->actingAs($user, 'sanctum');

        $this->getJson('/api/admin/orders')
            ->assertForbidden();
    }

    public function test_admin_can_list_orders(): void
    {
        $this->actingAsAdmin();

        $order = $this->createOrder();

        $this->getJson('/api/admin/orders')
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('orders.data.0.id', $order->id);
    }

    public function test_admin_can_view_order(): void
    {
        $this->actingAsAdmin();

        $order = $this->createOrder();

        $this->getJson("/api/admin/orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('order.id', $order->id);
    }

    public function test_cannot_confirm_order_without_email_confirmation(): void
    {
        $this->actingAsAdmin();

        $order = $this->createOrder();

        $this->patchJson(
            "/api/admin/orders/{$order->id}/status",
            ['status' => 'confirmed']
        )->assertUnprocessable();

        $this->assertSame('pending', $order->fresh()->status);
    }

    public function test_admin_can_confirm_verified_order(): void
    {
        $this->actingAsAdmin();

        $order = $this->createOrder([
            'email_confirmed_at' => now(),
            'email_confirm_token' => null,
        ]);

        $this->patchJson(
            "/api/admin/orders/{$order->id}/status",
            ['status' => 'confirmed']
        )->assertOk();

        $this->assertSame('confirmed', $order->fresh()->status);
    }

    public function test_admin_cannot_skip_order_statuses(): void
    {
        $this->actingAsAdmin();

        $order = $this->createOrder([
            'email_confirmed_at' => now(),
        ]);

        $this->patchJson(
            "/api/admin/orders/{$order->id}/status",
            ['status' => 'shipped']
        )->assertUnprocessable();

        $this->assertSame('pending', $order->fresh()->status);
    }

    public function test_admin_can_complete_order_lifecycle(): void
    {
        $this->actingAsAdmin();

        $order = $this->createOrder([
            'email_confirmed_at' => now(),
            'email_confirm_token' => null,
        ]);

        foreach (['confirmed', 'processing', 'shipped'] as $status) {
            $this->patchJson(
                "/api/admin/orders/{$order->id}/status",
                ['status' => $status]
            )->assertOk();

            $this->assertSame($status, $order->fresh()->status);
            $this->assertSame('unpaid', $order->fresh()->payment_status);
        }

        $this->postJson(
            "/api/admin/orders/{$order->id}/mark-paid"
        )->assertOk();

        $this->assertSame('paid', $order->fresh()->payment_status);

        $this->patchJson(
            "/api/admin/orders/{$order->id}/status",
            ['status' => 'completed']
        )->assertOk();

        $this->assertSame('completed', $order->fresh()->status);
    }

    public function test_completed_order_cannot_be_changed(): void
    {
        $this->actingAsAdmin();

        $order = $this->createOrder([
            'status' => 'completed',
            'email_confirmed_at' => now(),
        ]);

        $this->patchJson(
            "/api/admin/orders/{$order->id}/status",
            ['status' => 'cancelled']
        )->assertUnprocessable();

        $this->assertSame('completed', $order->fresh()->status);
    }

    public function test_admin_can_cancel_pending_order(): void
    {
        $this->actingAsAdmin();

        $order = $this->createOrder();

        $this->patchJson(
            "/api/admin/orders/{$order->id}/status",
            ['status' => 'cancelled']
        )->assertOk();

        $this->assertSame('cancelled', $order->fresh()->status);
    }

    public function test_admin_can_resend_confirmation_email(): void
    {
        Mail::fake();

        $this->actingAsAdmin();

        $order = $this->createOrder();

        $this->postJson(
            "/api/admin/orders/{$order->id}/resend-confirmation"
        )->assertOk()
            ->assertJsonPath('ok', true);

        Mail::assertQueued(
            ConfirmOrderMail::class,
            function (ConfirmOrderMail $mail) use ($order) {
                return $mail->order->id === $order->id
                    && $mail->hasTo($order->customer_email);
            }
        );

        Mail::assertQueued(ConfirmOrderMail::class, 1);
    }

    public function test_confirmed_email_cannot_be_resent(): void
    {
        Mail::fake();

        $this->actingAsAdmin();

        $order = $this->createOrder([
            'email_confirmed_at' => now(),
            'email_confirm_token' => null,
        ]);

        $this->postJson(
            "/api/admin/orders/{$order->id}/resend-confirmation"
        )->assertUnprocessable();

        Mail::assertNothingQueued();
    }

    public function test_cancelled_order_cannot_resend_confirmation(): void
    {
        Mail::fake();

        $this->actingAsAdmin();

        $order = $this->createOrder([
            'status' => 'cancelled',
        ]);

        $this->postJson(
            "/api/admin/orders/{$order->id}/resend-confirmation"
        )->assertUnprocessable();

        Mail::assertNothingQueued();
    }

    public function test_invalid_status_is_rejected(): void
    {
        $this->actingAsAdmin();

        $order = $this->createOrder();

        $this->patchJson(
            "/api/admin/orders/{$order->id}/status",
            ['status' => 'unknown']
        )->assertUnprocessable()
            ->assertJsonValidationErrors('status');
    }

    public function test_guest_cannot_mark_order_as_paid(): void
    {
        $order = $this->createOrder();

        $this->postJson("/api/admin/orders/{$order->id}/mark-paid")
            ->assertUnauthorized();

        $this->assertSame('unpaid', $order->fresh()->payment_status);
    }

    public function test_regular_user_cannot_mark_order_as_paid(): void
    {
        /** @var \App\Models\User $user */
        $user = User::factory()->create(['role' => 'user']);
        $this->actingAs($user, 'sanctum');
        $order = $this->createOrder();

        $this->postJson("/api/admin/orders/{$order->id}/mark-paid")
            ->assertForbidden();

        $this->assertSame('unpaid', $order->fresh()->payment_status);
    }

    public function test_admin_can_mark_order_as_paid_and_record_identity_without_changing_order_status(): void
    {
        $this->actingAsAdmin();
        /** @var \App\Models\User $admin */
        $admin = \Illuminate\Support\Facades\Auth::user();
        $order = $this->createOrder([
            'status' => 'processing',
            'payment_provider' => 'bank_transfer',
        ]);

        $this->postJson("/api/admin/orders/{$order->id}/mark-paid")
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('order.payment_status', 'paid')
            ->assertJsonPath('order.payment_recorded_by_admin_id', $admin->id)
            ->assertJsonPath('order.payment_recorded_by_admin.name', $admin->name)
            ->assertJsonPath('order.status', 'processing');

        $order->refresh();
        $this->assertSame('paid', $order->payment_status);
        $this->assertNotNull($order->paid_at);
        $this->assertSame($admin->id, $order->payment_recorded_by_admin_id);
        $this->assertSame('processing', $order->status);
    }

    public function test_paid_order_cannot_be_marked_as_paid_twice(): void
    {
        $this->actingAsAdmin();
        $order = $this->createOrder([
            'status' => 'shipped',
        ]);
        $url = "/api/admin/orders/{$order->id}/mark-paid";

        $this->postJson($url)->assertOk();
        $paidAt = $order->fresh()->paid_at;

        $this->postJson($url)->assertUnprocessable();

        $this->assertEquals($paidAt, $order->fresh()->paid_at);
    }

    public function test_cancelled_order_cannot_be_marked_as_paid(): void
    {
        $this->actingAsAdmin();
        $order = $this->createOrder(['status' => 'cancelled']);

        $this->postJson("/api/admin/orders/{$order->id}/mark-paid")
            ->assertUnprocessable();

        $order->refresh();
        $this->assertSame('unpaid', $order->payment_status);
        $this->assertNull($order->paid_at);
        $this->assertNull($order->payment_recorded_by_admin_id);
    }

    public function test_admin_order_details_include_payment_recording_admin(): void
    {
        $this->actingAsAdmin();
        /** @var \App\Models\User $admin */
        $admin = \Illuminate\Support\Facades\Auth::user();
        $order = $this->createOrder([
            'payment_status' => 'paid',
            'paid_at' => now(),
            'payment_recorded_by_admin_id' => $admin->id,
        ]);

        $this->getJson("/api/admin/orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('order.payment_recorded_by_admin.id', $admin->id)
            ->assertJsonPath('order.payment_recorded_by_admin.name', $admin->name);
    }

    public function test_unpaid_order_cannot_be_completed(): void
    {
        $this->actingAsAdmin();

        $order = $this->createOrder([
            'status' => 'shipped',
            'payment_status' => 'unpaid',
        ]);

        $this->patchJson(
            "/api/admin/orders/{$order->id}/status",
            ['status' => 'completed']
        )->assertUnprocessable()
            ->assertJsonPath(
                'message',
                'Неплатена поръчка не може да бъде завършена.'
            );

        $order->refresh();

        $this->assertSame('shipped', $order->status);
        $this->assertSame('unpaid', $order->payment_status);
    }

    public function test_shipped_unpaid_order_can_be_cancelled(): void
    {
        $this->actingAsAdmin();

        $order = $this->createOrder([
            'status' => 'shipped',
            'payment_status' => 'unpaid',
        ]);

        $this->patchJson(
            "/api/admin/orders/{$order->id}/status",
            ['status' => 'cancelled']
        )->assertOk();

        $order->refresh();

        $this->assertSame('cancelled', $order->status);
        $this->assertSame('unpaid', $order->payment_status);
    }

    public function test_paid_order_cannot_be_cancelled(): void
    {
        $this->actingAsAdmin();

        foreach (['pending', 'confirmed', 'processing', 'shipped'] as $status) {
            $order = $this->createOrder([
                'status' => $status,
                'payment_status' => 'paid',
                'paid_at' => now(),
            ]);

            $this->patchJson(
                "/api/admin/orders/{$order->id}/status",
                ['status' => 'cancelled']
            )->assertUnprocessable()
                ->assertJsonPath(
                    'message',
                    'Платена поръчка не може да бъде отказана.'
                );

            $order->refresh();

            $this->assertSame($status, $order->status);
            $this->assertSame('paid', $order->payment_status);
            $this->assertNotNull($order->paid_at);
        }
    }

    public function test_cash_on_delivery_cannot_be_paid_before_shipping(): void
    {
        $this->actingAsAdmin();

        foreach (['pending', 'confirmed', 'processing'] as $status) {
            $order = $this->createOrder([
                'status' => $status,
                'payment_provider' => 'cash_on_delivery',
            ]);

            $this->postJson(
                "/api/admin/orders/{$order->id}/mark-paid"
            )->assertUnprocessable();

            $order->refresh();

            $this->assertSame($status, $order->status);
            $this->assertSame('unpaid', $order->payment_status);
            $this->assertNull($order->paid_at);
            $this->assertNull($order->payment_recorded_by_admin_id);
        }
    }

    public function test_cash_on_delivery_can_be_paid_after_shipping(): void
    {
        $this->actingAsAdmin();

        $order = $this->createOrder([
            'status' => 'shipped',
            'payment_provider' => 'cash_on_delivery',
        ]);

        $this->postJson(
            "/api/admin/orders/{$order->id}/mark-paid"
        )->assertOk();

        $order->refresh();

        $this->assertSame('shipped', $order->status);
        $this->assertSame('paid', $order->payment_status);
        $this->assertNotNull($order->paid_at);
    }

    public function test_unpaid_bank_transfer_order_cannot_be_shipped(): void
    {
        $this->actingAsAdmin();

        $order = $this->createOrder([
            'status' => 'processing',
            'payment_provider' => 'bank_transfer',
        ]);

        $this->patchJson(
            "/api/admin/orders/{$order->id}/status",
            ['status' => 'shipped']
        )->assertUnprocessable();

        $order->refresh();

        $this->assertSame('processing', $order->status);
        $this->assertSame('unpaid', $order->payment_status);
    }

    public function test_paid_bank_transfer_order_can_be_shipped(): void
    {
        $this->actingAsAdmin();

        $order = $this->createOrder([
            'status' => 'processing',
            'payment_provider' => 'bank_transfer',
        ]);

        $this->postJson(
            "/api/admin/orders/{$order->id}/mark-paid"
        )->assertOk();

        $this->patchJson(
            "/api/admin/orders/{$order->id}/status",
            ['status' => 'shipped']
        )->assertOk();

        $order->refresh();

        $this->assertSame('shipped', $order->status);
        $this->assertSame('paid', $order->payment_status);
    }
}
