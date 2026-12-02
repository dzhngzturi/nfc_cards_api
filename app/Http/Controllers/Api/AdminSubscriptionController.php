<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Profile;
use App\Services\CardSubscriptionService;
use Illuminate\Http\Request;

class AdminSubscriptionController extends Controller
{
    /**
     * GET /api/admin/subscriptions
     *
     * Списък с клиентски профили и абонаменти.
     */
    public function index(Request $request, CardSubscriptionService $subscriptionService)
    {
        $query = Profile::query()
            ->with([
                'user',
                'cards' => fn($query) => $query->where('status', 'active')
                    ->select('id', 'profile_id', 'uid', 'status')->orderBy('id'),
                'subscriptions' => function ($query) {
                    $query->with('payment.confirmedBy')
                        ->orderByDesc('ends_at');
                },
            ])
            ->where(function ($query) {
                $query->whereHas('subscriptions')
                    ->orWhereHas('user', fn($user) => $user->where('role', 'user'));
            });

        $filter = $request->validate(['status' => 'nullable|in:active,expired,not_activated,inactive,not_started'])['status'] ?? null;
        $counts = ['total' => 0, 'active' => 0, 'expired' => 0, 'not_activated' => 0, 'inactive' => 0, 'not_started' => 0];
        $matchingIds = [];
        // Use the same status rules for counts and filtering, independent of pagination.
        $base = (clone $query)->without(['user', 'cards', 'subscriptions'])->with('subscriptions');
        foreach ($base->lazyById(200) as $profile) {
            $status = $this->displayStatus($profile, $subscriptionService->getSummary($profile));
            $group = $status === 'expiring_soon' ? 'active' : $status;
            $counts['total']++;
            $counts[$group]++;
            if ($filter === $group) {
                $matchingIds[] = $profile->id;
            }
        }
        if ($filter !== null) {
            $query->whereIntegerInRaw('id', $matchingIds);
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));

            $query->where(function ($q) use ($search) {
                $q->where('full_name', 'like', "%{$search}%")
                    ->orWhere('company', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($userQuery) use ($search) {
                        $userQuery->where('email', 'like', "%{$search}%");
                    });
            });
        }

        $paginator = $query->orderByDesc('id')->paginate(20);

        $paginator->getCollection()->transform(function (Profile $profile) use ($subscriptionService) {
            $summary = $subscriptionService->getSummary($profile);
            $status = $this->displayStatus($profile, $summary);
            $now = now();
            foreach ($profile->subscriptions as $period) {
                $periodStatus = $period->status;
                if ($periodStatus === 'active') {
                    $periodStatus = $period->ends_at->lte($now)
                        ? 'expired'
                        : ($period->starts_at->gt($now) ? 'not_started' : 'active');
                }
                $period->setAttribute('display_status', $periodStatus);
            }
            $profile->setAttribute('subscription_status', $status);
            $profile->setAttribute(
                'can_activate_included_year',
                $profile->cards->isNotEmpty()
                    && !$profile->subscriptions->contains('plan', 'included_year')
            );
            $profile->setAttribute('activation_card_id', $profile->cards->first()?->id);
            $profile->setAttribute('days_remaining', $summary['days_remaining']);
            $profile->setAttribute('subscription_summary', $summary);
            return $profile;
        });

        return response()->json(array_merge($paginator->toArray(), ['statistics' => $counts]));
    }


    private function displayStatus(Profile $profile, array $summary): string
    {
        $status = $summary['status'];
        // Preserve legacy admin status values for the existing frontend.
        if ($summary['is_active']) {
            $status = $summary['days_remaining'] <= 30 ? 'expiring_soon' : 'active';
        } elseif ($status === 'not_activated') {
            $status = $profile->subscriptions->contains(fn($period) =>
            $period->status === 'active' && $period->starts_at->gt(now()))
                ? 'not_started' : ($profile->subscriptions->isEmpty() ? 'not_activated' : 'inactive');
        }
        return $status;
    }

    /**
     * POST /api/admin/subscriptions/{profile}/renew
     *
     * Подновяване след потвърдено плащане.
     */
    public function preview(Request $request, Profile $profile, CardSubscriptionService $subscriptionService)
    {
        $data = $request->validate(['months' => 'required|integer|in:1,12']);
        return response()->json($subscriptionService->renewalPeriod($profile, (int) $data['months']));
    }

    public function renew(
        Request $request,
        Profile $profile,
        CardSubscriptionService $subscriptionService
    ) {
        $data = $request->validate([
            'months' => ['required', 'integer', 'in:1,12'],
            'idempotency_key' => ['required', 'uuid'],
            'payment_method' => [
                'required',
                'in:cash,bank_transfer',
            ],
            'payment_confirmed' => [
                'required',
                'accepted',
            ],
        ]);

        $subscription = $subscriptionService->renew(
            $profile,
            (int) $data['months'],
            $data['idempotency_key'],
            $data['payment_method'],
            (int) $request->user()->id
        );

        return response()->json([
            'ok' => true,
            'message' => 'Плащането е потвърдено и абонаментът е подновен успешно.',
            'subscription' => $subscription->load('payment'),
        ], 201);
    }
}
