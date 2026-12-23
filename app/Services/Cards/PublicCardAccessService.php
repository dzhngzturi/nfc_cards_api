<?php

namespace App\Services\Cards;

use App\Models\Card;
use App\Models\Profile;
use App\Services\Subscriptions\CardSubscriptionService;
use Illuminate\Http\Exceptions\HttpResponseException;

class PublicCardAccessService
{
    public function __construct(
        private readonly CardSubscriptionService $subscriptions
    ) {}

    /**
     * Resolve the same eligible card and profile for every public card endpoint.
     *
     * @return array{card: Card, profile: Profile}
     */
    public function resolve(string $uid): array
    {
        $card = Card::query()
            ->where('uid', $uid)
            ->where('status', 'active')
            ->whereHas('user', function ($query) {
                $query->where('is_active', true);
            })
            ->with(['profile', 'user.profile'])
            ->firstOrFail();

        $owner = $card->user;

        // Only a missing explicit profile link uses the legacy owner fallback.
        // A mismatched explicit link must never expose another user's profile.
        $profile = $card->profile_id === null
            ? $owner?->profile
            : $card->profile;

        if (
            ! $owner
            || ! $owner->is_active
            || ! $profile
            || ! $profile->is_public
            || (int) $profile->user_id !== (int) $owner->id
        ) {
            abort(404);
        }

        if (! $this->subscriptions->isActive($profile)) {
            throw new HttpResponseException(response()->json([
                'message' => 'Абонаментът на тази дигитална визитка е изтекъл или не е активиран.',
                'code' => 'SUBSCRIPTION_REQUIRED',
            ], 403));
        }

        return ['card' => $card, 'profile' => $profile];
    }
}
