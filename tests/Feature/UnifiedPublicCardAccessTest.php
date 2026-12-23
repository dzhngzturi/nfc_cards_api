<?php

namespace Tests\Feature;

use App\Mail\LeadSubmittedMail;
use App\Models\Card;
use App\Models\Profile;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UnifiedPublicCardAccessTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): User
    {
        $owner = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $owner->profile()->firstOrFail()->update([
            'is_public' => true,
            'email' => 'contact@example.test',
        ]);

        return $owner;
    }

    private function subscribe(Profile $profile): Subscription
    {
        return Subscription::create([
            'profile_id' => $profile->id,
            'plan' => 'included_year',
            'status' => 'active',
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addYear(),
        ]);
    }

    private function makeCard(User $owner, ?int $profileId): Card
    {
        return Card::create([
            'user_id' => $owner->id,
            'profile_id' => $profileId,
            'uid' => 'unified-public-access-card',
            'status' => 'active',
            'label' => 'Test card',
        ]);
    }

    public static function deniedCases(): array
    {
        return [
            'unknown UID' => ['unknown', 404],
            'inactive card' => ['inactive', 404],
            'disabled owner' => ['disabled', 404],
            'private profile' => ['private', 404],
            'missing profile' => ['missing', 404],
            'foreign profile with active subscription' => ['foreign', 404],
            'no subscription' => ['no subscription', 403],
            'expired at current instant' => ['expired', 403],
            'future subscription' => ['future', 403],
        ];
    }

    #[DataProvider('deniedCases')]
    public function test_denied_cards_have_identical_access_rules_without_side_effects(
        string $case,
        int $status
    ): void {
        Mail::fake();
        $owner = $this->owner();
        $profile = $owner->profile()->firstOrFail();
        $card = $this->makeCard($owner, $profile->id);
        $subscription = $this->subscribe($profile);

        switch ($case) {
            case 'unknown':
                break;
            case 'inactive':
                $card->update(['status' => 'inactive']);
                break;
            case 'disabled':
                $owner->forceFill(['is_active' => false])->save();
                break;
            case 'private':
                $profile->update(['is_public' => false]);
                break;
            case 'missing':
                $card->update(['profile_id' => null]);
                $subscription->delete();
                $profile->delete();
                break;
            case 'foreign':
                $other = $this->owner();
                $foreignProfile = $other->profile()->firstOrFail();
                $this->subscribe($foreignProfile);
                $card->update(['profile_id' => $foreignProfile->id]);
                break;
            case 'no subscription':
                $subscription->delete();
                break;
            case 'expired':
                $subscription->update(['ends_at' => now()]);
                break;
            case 'future':
                $subscription->update(['starts_at' => now()->addDay()]);
                break;
        }

        $uid = $case === 'unknown' ? 'unknown-public-card' : $card->uid;
        $url = "/api/public/cards/$uid";

        $responses = [
            $this->getJson($url),
            $this->postJson($url . '/events', ['event' => 'view', 'session_id' => 'blocked']),
            $this->postJson($url . '/lead', ['name' => 'Blocked contact', 'phone' => '0888123456']),
        ];

        foreach ($responses as $response) {
            $response->assertStatus($status);

            if ($status === 403) {
                $response->assertExactJson([
                    'message' => 'Абонаментът на тази дигитална визитка е изтекъл или не е активиран.',
                    'code' => 'SUBSCRIPTION_REQUIRED',
                ]);
            }
        }

        $this->assertNull($card->fresh()->last_scanned_at);
        $this->assertDatabaseCount('card_events', 0);
        $this->assertDatabaseCount('contact_leads', 0);
        Mail::assertNothingSent();
    }

    public static function validCases(): array
    {
        return [
            'explicit profile' => [true],
            'legacy owner profile fallback' => [false],
        ];
    }

    #[DataProvider('validCases')]
    public function test_allowed_card_uses_the_same_profile_for_scan_event_and_lead(bool $explicit): void
    {
        Mail::fake();

        $owner = $this->owner();
        $profile = $owner->profile()->firstOrFail();
        $this->subscribe($profile);
        $card = $this->makeCard($owner, $explicit ? $profile->id : null);
        $url = "/api/public/cards/{$card->uid}";

        $this->postJson($url . '/events', ['event' => 'view', 'session_id' => 'allowed'])
            ->assertCreated()->assertJsonPath('ok', true);
        $this->postJson($url . '/lead', ['name' => 'Allowed contact', 'phone' => '0888123456'])
            ->assertCreated()->assertJsonPath('ok', true);

        // Only a scan changes last_scanned_at, not analytics or lead submission.
        $this->assertNull($card->fresh()->last_scanned_at);
        $this->getJson($url)->assertOk()
            ->assertJsonPath('card.uid', $card->uid)
            ->assertJsonPath('profile.id', $profile->id);
        $this->assertNotNull($card->fresh()->last_scanned_at);
        $this->assertDatabaseHas('card_events', [
            'card_id' => $card->id,
            'profile_id' => $profile->id,
            'event' => 'view',
        ]);
        $this->assertDatabaseHas('contact_leads', [
            'card_id' => $card->id,
            'profile_id' => $profile->id,
            'name' => 'Allowed contact',
        ]);

        Mail::assertSent(LeadSubmittedMail::class, function (LeadSubmittedMail $mail) use ($profile) {
            return $mail->hasTo($profile->email);
        });

        // Resolving a legacy card must not mutate its assignment.
        $this->assertSame($explicit ? $profile->id : null, $card->fresh()->profile_id);
    }

    public function test_missing_contact_email_does_not_prevent_saving_a_lead(): void
    {
        Mail::fake();
        $owner = $this->owner();
        $profile = $owner->profile()->firstOrFail();
        $profile->update(['email' => null]);
        $this->subscribe($profile);
        $card = $this->makeCard($owner, $profile->id);

        $this->postJson("/api/public/cards/{$card->uid}/lead", [
            'name' => 'Saved without mail',
            'phone' => '0888123456',
        ])->assertCreated()->assertJsonPath('ok', true);

        $this->assertDatabaseHas('contact_leads', [
            'profile_id' => $profile->id,
            'card_id' => $card->id,
            'name' => 'Saved without mail',
        ]);
        Mail::assertNothingSent();
    }
}
