<?php

namespace App\Http\Controllers\Api\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Card;
use App\Models\CardEvent;
use App\Models\ContactLead;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class DashboardController extends Controller
{
    /**
     * Helper:
     * - days = 0  => Today (from start of day)
     * - days >= 1 => Last N calendar days (including today)
     */
    private function resolveFrom(int $days): Carbon
    {
        // Today mode
        if ($days <= 0) {
            return Carbon::now()->startOfDay();
        }

        $days = max(1, min($days, 365));

        // "Last N days" as calendar days, incl. today:
        // 7 => today + prev 6 days
        return Carbon::now()->subDays($days - 1)->startOfDay();
    }

    /**
     * GET /api/dashboard/overview?days=30
     * cards[].stats.{views,unique_sessions,calls,saves,shares,social_clicks,leads}
     */
    public function overview(Request $request)
    {
        $user = $request->user();

        $profileIds = $user->profile()->pluck('id');

        $days = (int) $request->query('days', 30);
        $from = $this->resolveFrom($days);

        $cards = Card::query()
            ->where('user_id', $user->id)
            ->select(['id', 'uid', 'label', 'status', 'last_scanned_at'])
            ->latest('id')
            ->get();

        $cardIds = $cards->pluck('id')->all();

        if (empty($cardIds)) {
            return response()->json([
                'ok' => true,
                'days' => $days,
                'cards' => [],
            ]);
        }

        // Events agg (from $from)
        $eventsAgg = CardEvent::query()
            ->whereIn('card_id', $cardIds)
            ->whereIn('profile_id', $profileIds)
            ->where('created_at', '>=', $from)
            ->selectRaw('card_id, event, COUNT(*) as c')
            ->groupBy('card_id', 'event')
            ->get()
            ->groupBy('card_id');

        // Unique sessions agg (from $from) — ignore null/empty
        $uniqueSessionsAgg = CardEvent::query()
            ->whereIn('card_id', $cardIds)
            ->whereIn('profile_id', $profileIds)
            ->where('created_at', '>=', $from)
            ->whereNotNull('session_id')
            ->where('session_id', '!=', '')
            ->selectRaw('card_id, COUNT(DISTINCT session_id) as c')
            ->groupBy('card_id')
            ->pluck('c', 'card_id');

        // Leads agg (from $from)
        $leadsAgg = ContactLead::query()
            ->whereIn('card_id', $cardIds)
            ->whereIn('profile_id', $profileIds)
            ->where('created_at', '>=', $from)
            ->selectRaw('card_id, COUNT(*) as c')
            ->groupBy('card_id')
            ->pluck('c', 'card_id');

        $result = $cards->map(function ($card) use ($eventsAgg, $leadsAgg, $uniqueSessionsAgg) {
            $events  = $eventsAgg->get($card->id, collect());
            $byEvent = $events->pluck('c', 'event');

            $socialClicks =
                (int) ($byEvent['click_social_linkedin'] ?? 0) +
                (int) ($byEvent['click_social_instagram'] ?? 0) +
                (int) ($byEvent['click_social_facebook'] ?? 0) +
                (int) ($byEvent['click_social_tiktok'] ?? 0) +
                (int) ($byEvent['click_social_twitter'] ?? 0);

            return [
                'uid' => $card->uid,
                'label' => $card->label,
                'status' => $card->status,
                'last_scanned_at' => $card->last_scanned_at,
                'stats' => [
                    'views'  => (int) ($byEvent['view'] ?? 0),
                    'unique_sessions' => (int) ($uniqueSessionsAgg[$card->id] ?? 0),
                    'calls'  => (int) ($byEvent['click_call'] ?? 0),
                    'saves'  => (int) ($byEvent['click_save_contact'] ?? 0),
                    'shares' => (int) ($byEvent['click_share'] ?? 0),
                    'social_clicks' => $socialClicks,
                    'leads'  => (int) ($leadsAgg[$card->id] ?? 0),
                ],
            ];
        });

        return response()->json([
            'ok' => true,
            'days' => $days,
            'cards' => $result,
        ]);
    }

    /**
     * GET /api/dashboard/cards/{uid}/stats?days=30
     */
    public function cardStats(Request $request, string $uid)
    {
        $user = $request->user();
        $profileIds = $user->profile()->pluck('id');

        $days = (int) $request->query('days', 30);
        $from = $this->resolveFrom($days);

        $card = Card::query()
            ->where('uid', $uid)
            ->where('user_id', $user->id)
            ->firstOrFail();

        $byEvent = CardEvent::query()
            ->where('card_id', $card->id)
            ->whereIn('profile_id', $profileIds)
            ->where('created_at', '>=', $from)
            ->selectRaw('event, COUNT(*) as c')
            ->groupBy('event')
            ->pluck('c', 'event');

        // Unique sessions (ignore null/empty)
        $uniqueSessions = (int) CardEvent::query()
            ->where('card_id', $card->id)
            ->whereIn('profile_id', $profileIds)
            ->where('created_at', '>=', $from)
            ->whereNotNull('session_id')
            ->where('session_id', '!=', '')
            ->distinct('session_id')
            ->count('session_id');

        $leads = (int) ContactLead::query()
            ->where('card_id', $card->id)
            ->whereIn('profile_id', $profileIds)
            ->where('created_at', '>=', $from)
            ->count();

        $viewsByDay = CardEvent::query()
            ->where('card_id', $card->id)
            ->whereIn('profile_id', $profileIds)
            ->where('created_at', '>=', $from)
            ->where('event', 'view')
            ->selectRaw('DATE(created_at) as d, COUNT(*) as c')
            ->groupBy('d')
            ->orderBy('d')
            ->get();

        $socialClicks =
            (int) ($byEvent['click_social_linkedin'] ?? 0) +
            (int) ($byEvent['click_social_instagram'] ?? 0) +
            (int) ($byEvent['click_social_facebook'] ?? 0) +
            (int) ($byEvent['click_social_tiktok'] ?? 0) +
            (int) ($byEvent['click_social_twitter'] ?? 0);

        return response()->json([
            'ok' => true,
            'days' => $days,
            'card' => [
                'uid' => $card->uid,
                'label' => $card->label,
                'status' => $card->status,
                'last_scanned_at' => $card->last_scanned_at,
            ],
            'totals' => [
                'views' => (int) ($byEvent['view'] ?? 0),
                'unique_sessions' => $uniqueSessions,
                'click_call' => (int) ($byEvent['click_call'] ?? 0),
                'click_save_contact' => (int) ($byEvent['click_save_contact'] ?? 0),
                'click_share' => (int) ($byEvent['click_share'] ?? 0),
                'social_clicks' => $socialClicks,
                'click_leave_contact' => (int) ($byEvent['click_leave_contact'] ?? 0),
                'exchange_unlocked' => (int) ($byEvent['exchange_unlocked'] ?? 0),
                'jumplink_prompt_open' => (int) ($byEvent['jumplink_prompt_open'] ?? 0),
                'jumplink_continue' => (int) ($byEvent['jumplink_continue'] ?? 0),
                'leads' => $leads,
            ],
            'series' => [
                'views_by_day' => $viewsByDay,
            ],
        ]);
    }
}
