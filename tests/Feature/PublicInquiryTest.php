<?php

namespace Tests\Feature;

use App\Models\Inquiry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class PublicInquiryTest extends TestCase
{
    use RefreshDatabase;

    private function payload(): array
    {
        return [
            'full_name' => 'Test Customer',
            'email' => 'customer@example.com',
            'phone' => '0888123456',
            'message' => 'I would like more information.',
        ];
    }

    public function test_guest_can_submit_inquiry(): void
    {
        $response = $this->postJson('/api/public/inquiries', [
            ...$this->payload(),
            'email' => ' CUSTOMER@example.com ',
            'ip' => '203.0.113.99',
            'status' => 'closed',
        ])->assertCreated()->assertJsonPath('ok', true);

        $this->assertDatabaseHas('inquiries', [
            'id' => $response->json('id'),
            'email' => 'customer@example.com',
            'ip' => '127.0.0.1',
            'status' => 'new',
            'source' => 'website',
        ]);
    }

    public function test_cooldown_rejects_another_inquiry_from_same_ip(): void
    {
        $this->travelTo(now()->startOfSecond());
        $this->postJson('/api/public/inquiries', $this->payload())
            ->assertCreated();

        $this->travel(59)->seconds();
        $this->postJson('/api/public/inquiries', [
            ...$this->payload(),
            'email' => 'other@example.com',
            'message' => 'Different inquiry.',
        ])->assertStatus(429)
            ->assertJsonPath('ok', false);

        $this->assertDatabaseCount('inquiries', 1);

        $this->travel(2)->seconds();
        $this->postJson('/api/public/inquiries', $this->payload())
            ->assertCreated();

        $this->assertDatabaseCount('inquiries', 2);
    }

    public function test_different_ips_can_submit_without_waiting(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10'])
            ->postJson('/api/public/inquiries', $this->payload())
            ->assertCreated();

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.11'])
            ->postJson('/api/public/inquiries', $this->payload())
            ->assertCreated();

        $this->assertDatabaseCount('inquiries', 2);
    }

    public function test_invalid_inquiry_does_not_start_cooldown(): void
    {
        $this->postJson('/api/public/inquiries', [
            ...$this->payload(),
            'email' => 'invalid',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->postJson('/api/public/inquiries', $this->payload())
            ->assertCreated();

        $this->assertDatabaseCount('inquiries', 1);
    }

    public function test_long_referer_header_fits_database_column(): void
    {
        $referrer = 'https://example.com/' . str_repeat('a', 500);

        $response = $this->withHeader('Referer', $referrer)
            ->postJson('/api/public/inquiries', $this->payload())
            ->assertCreated();

        $this->assertDatabaseHas('inquiries', [
            'id' => $response->json('id'),
            'referrer' => substr($referrer, 0, 255),
        ]);
    }

    public function test_lock_is_released_if_inquiry_creation_fails(): void
    {
        $fail = true;

        Inquiry::creating(function () use (&$fail): void {
            if ($fail) {
                throw new RuntimeException('Simulated inquiry creation failure.');
            }
        });

        $this->withoutExceptionHandling();

        try {
            $this->postJson('/api/public/inquiries', $this->payload());
            $this->fail('Expected inquiry creation to fail.');
        } catch (RuntimeException $exception) {
            $this->assertSame(
                'Simulated inquiry creation failure.',
                $exception->getMessage()
            );
        }

        $this->assertDatabaseCount('inquiries', 0);
        $fail = false;

        $this->postJson('/api/public/inquiries', $this->payload())
            ->assertCreated();

        $this->assertDatabaseCount('inquiries', 1);
    }
}
