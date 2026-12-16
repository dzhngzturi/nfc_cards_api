<?php

namespace App\Http\Controllers\Api\Cards;

use App\Http\Controllers\Controller;
use App\Models\Card;
use App\Services\Subscriptions\CardSubscriptionService;
use Illuminate\Http\Request;

class CardController extends Controller
{
    /**
     * GET /api/cards
     * Клиентът вижда само собствените си карти.
     */
    public function index(Request $request)
    {
        $cards = Card::query()
            ->where('user_id', $request->user()->id)
            ->with(['profile', 'user.profile'])
            ->orderByDesc('id')
            ->get();

        return response()->json($cards);
    }

    /**
     * GET /api/cards/{card}
     * Клиентът вижда само своя карта.
     */
    public function show(Request $request, Card $card)
    {
        $this->authorizeCard($request, $card);

        $card->load(['profile', 'user.profile']);

        return response()->json($card);
    }

    /**
     * GET /api/public/cards/{uid}
     * Публично сканиране чрез NFC или QR.
     */
    public function scan(string $uid, CardSubscriptionService $subscriptionService)
    {
        $card = Card::query()
            ->where('uid', $uid)
            ->where('status', 'active')
            ->whereHas('user', function ($query) {
                $query->where('is_active', true);
            })
            ->with(['profile.user', 'user.profile'])
            ->firstOrFail();

        $profile = $card->profile
            ?? $card->user?->profile;

        if (! $profile || ! $profile->is_public || ! $profile->user?->is_active) {
            abort(404);
        }

        $hasActiveSubscription = $subscriptionService->isActive($profile);

        if (! $hasActiveSubscription) {
            return response()->json([
                'message' => 'Абонаментът на тази дигитална визитка е изтекъл или не е активиран.',
                'code' => 'SUBSCRIPTION_REQUIRED',
            ], 403);
        }

        $card->forceFill([
            'last_scanned_at' => now(),
        ])->save();

        return response()->json([
            'card' => [
                'id' => $card->id,
                'uid' => $card->uid,
                'label' => $card->label,
            ],
            'profile' => $profile->only([
                'id',
                'full_name',
                'job_title',
                'company',
                'avatar_url',
                'avatar_position',
                'cover_image_url',
                'cover_position',
                'bio',
                'phone',
                'email',
                'website',
                'social_links',
                'mode',
                'jumplink_url',
                'slug',
            ]),
        ]);
    }

    /**
     * Проверка за собственост.
     */
    protected function authorizeCard(
        Request $request,
        Card $card
    ): void {
        if ((int) $card->user_id !== (int) $request->user()->id) {
            abort(403, 'Forbidden');
        }
    }
}
