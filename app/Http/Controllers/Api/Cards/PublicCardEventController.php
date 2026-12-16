<?php

namespace App\Http\Controllers\Api\Cards;

use App\Http\Controllers\Controller;
use App\Models\Card;
use App\Models\CardEvent;
use App\Services\Subscriptions\CardSubscriptionService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class PublicCardEventController extends Controller
{
    private const ALLOWED_EVENTS = [
        'view',
        'click_call',
        'click_email',
        'click_website',
        'click_save_contact',
        'click_share',
        'click_leave_contact',
        'exchange_unlocked',
        'jumplink_prompt_open',
        'jumplink_continue',
    ];

    private const SOCIAL_KEYS = [
        'facebook',
        'instagram',
        'linkedin',
        'tiktok',
        'twitter',
        'x',
        'youtube',
        'whatsapp',
        'viber',
        'telegram',
        'signal',
        'messenger',
        'revolut',
        'paypal',
        'github',
        'behance',
        'dribbble',
        'pinterest',
        'snapchat',
        'threads',
        'discord',
        'skype',
        'zoom',
        'calendly',
        'tripadvisor',
        'booking',
        'airbnb',
        'google_maps',
        'waze',
        'website',
    ];

    public function store(Request $request, string $uid, CardSubscriptionService $subscriptionService)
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

        $data = $request->validate([
            'event' => ['required', 'string', 'max:64'],
            'social_key' => ['nullable', 'string', 'max:32'],
            'session_id' => ['nullable', 'string', 'max:64'],
            'page' => ['nullable', 'string', 'max:128'],
            'device' => ['nullable', 'string', 'max:32'],
            'os' => ['nullable', 'string', 'max:32'],
            'browser' => ['nullable', 'string', 'max:32'],
            'referrer' => ['nullable', 'string', 'max:255'],
        ]);

        $event = $data['event'];
        $socialKey = $data['social_key'] ?? null;

        // Legacy формат: click_social + social_key
        if ($event === 'click_social') {
            if (! $socialKey) {
                throw ValidationException::withMessages([
                    'social_key' => ['Social key is required.'],
                ]);
            }

            $event = 'click_social_' . $socialKey;
        }

        if (str_starts_with($event, 'click_social_')) {
            $suffix = substr(
                $event,
                strlen('click_social_')
            );

            if (! in_array($suffix, self::SOCIAL_KEYS, true)) {
                throw ValidationException::withMessages([
                    'event' => ['Invalid social event.'],
                ]);
            }

            if ($socialKey && $socialKey !== $suffix) {
                throw ValidationException::withMessages([
                    'social_key' => ['Social key mismatch.'],
                ]);
            }

            $socialKey = $suffix;
        } elseif (! in_array($event, self::ALLOWED_EVENTS, true)) {
            throw ValidationException::withMessages([
                'event' => ['Invalid event.'],
            ]);
        }

        $sessionId = $data['session_id'] ?? null;

        $dedupSeconds = null;

        if ($event === 'view') {
            $dedupSeconds = 60;
        } elseif (str_starts_with($event, 'click_')) {
            $dedupSeconds = 3;
        } elseif ($event === 'exchange_unlocked') {
            $dedupSeconds = 3600;
        }

        if ($dedupSeconds !== null && $sessionId) {
            $recent = CardEvent::query()
                ->where('card_id', $card->id)
                ->where('profile_id', $profile->id)
                ->where('session_id', $sessionId)
                ->where('event', $event)
                ->where(
                    'created_at',
                    '>=',
                    now()->subSeconds($dedupSeconds)
                )
                ->exists();

            if ($recent) {
                return response()->json([
                    'ok' => true,
                    'skipped' => true,
                    'reason' =>
                    "dedup_{$event}_{$dedupSeconds}s",
                ]);
            }
        }

        $row = CardEvent::create([
            'card_id' => $card->id,
            'profile_id' => $profile->id,
            'event' => $event,
            'social_key' => $socialKey,
            'session_id' => $sessionId,
            'page' => $data['page'] ?? null,
            'device' => $data['device'] ?? null,
            'os' => $data['os'] ?? null,
            'browser' => $data['browser'] ?? null,
            'referrer' => $data['referrer'] ?? null,
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return response()->json([
            'ok' => true,
            'id' => $row->id,
        ], 201);
    }
}
