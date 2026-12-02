<?php

namespace App\Services\Analytics;

use App\Models\CardEvent;
use App\Models\ContactLead;
use Illuminate\Support\Carbon;
use App\Models\Card;
use Illuminate\Support\Facades\DB;

class AdminAnalyticsService
{
    public function overview(int $days = 30): array
    {
        $from = Carbon::now()->subDays(
            max(1, min($days, 365))
        );

        $byEvent = CardEvent::query()
            ->where('created_at', '>=', $from)
            ->selectRaw('event, COUNT(*) as c')
            ->groupBy('event')
            ->pluck('c', 'event');

        $uniqueSessions = (int) CardEvent::query()
            ->where('created_at', '>=', $from)
            ->whereNotNull('session_id')
            ->where('session_id', '!=', '')
            ->distinct('session_id')
            ->count('session_id');

        $leads = (int) ContactLead::query()
            ->where('created_at', '>=', $from)
            ->count();

        $socialClicksTotal = (int) CardEvent::query()
            ->where('created_at', '>=', $from)
            ->where('event', 'like', 'click_social_%')
            ->count();

        $socialBreakdown = CardEvent::query()
            ->where('created_at', '>=', $from)
            ->where('event', 'like', 'click_social_%')
            ->whereNotNull('social_key')
            ->where('social_key', '!=', '')
            ->selectRaw('social_key, COUNT(*) as c')
            ->groupBy('social_key')
            ->orderByDesc('c')
            ->get()
            ->map(fn($r) => [
                'social' => $r->social_key,
                'count' => (int) $r->c,
            ]);

        $socialByCard = CardEvent::query()
            ->join('cards', 'cards.id', '=', 'card_events.card_id')
            ->where('card_events.created_at', '>=', $from)
            ->where('card_events.event', 'like', 'click_social_%')
            ->whereNotNull('card_events.social_key')
            ->where('card_events.social_key', '!=', '')
            ->selectRaw(
                'cards.uid, cards.label, card_events.social_key, COUNT(*) as c'
            )
            ->groupBy(
                'cards.uid',
                'cards.label',
                'card_events.social_key'
            )
            ->orderByDesc('c')
            ->get()
            ->groupBy('uid')
            ->map(function ($rows) {
                return $rows->map(fn($r) => [
                    'social' => $r->social_key,
                    'count' => (int) $r->c,
                ])->values();
            });

        $viewsByDay = CardEvent::query()
            ->where('created_at', '>=', $from)
            ->where('event', 'view')
            ->selectRaw('DATE(created_at) as d, COUNT(*) as c')
            ->groupByRaw('DATE(created_at)')
            ->orderBy('d')
            ->get();

        return [
            'ok' => true,
            'days' => $days,
            'totals' => [
                'views' => (int) ($byEvent['view'] ?? 0),
                'unique_sessions' => $uniqueSessions,
                'click_call' => (int) ($byEvent['click_call'] ?? 0),
                'click_save_contact' => (int) ($byEvent['click_save_contact'] ?? 0),
                'click_share' => (int) ($byEvent['click_share'] ?? 0),
                'click_leave_contact' => (int) ($byEvent['click_leave_contact'] ?? 0),
                'exchange_unlocked' => (int) ($byEvent['exchange_unlocked'] ?? 0),
                'jumplink_prompt_open' => (int) ($byEvent['jumplink_prompt_open'] ?? 0),
                'jumplink_continue' => (int) ($byEvent['jumplink_continue'] ?? 0),
                'social_clicks' => $socialClicksTotal,
                'leads' => $leads,
            ],
            'social' => [
                'breakdown' => $socialBreakdown,
                'by_card' => $socialByCard,
            ],
            'series' => [
                'views_by_day' => $viewsByDay,
            ],
        ];
    }


    public function cards(int $days = 30, string $q = '', string $sort = 'views', string $dir = 'desc'): array
    {
        $from = Carbon::now()->subDays(max(1, min($days, 365)));

        $q = trim($q);
        $dir = strtolower($dir) === 'asc' ? 'asc' : 'desc';

        $allowedSort = [
            'views',
            'calls',
            'unique_sessions',
            'leads',
            'social_clicks',
            'last_scanned_at',
            'created_at',
            'status',
        ];

        if (!in_array($sort, $allowedSort, true)) {
            $sort = 'views';
        }

        $eventsAggSub = CardEvent::query()
            ->where('created_at', '>=', $from)
            ->selectRaw("
            card_id,
            SUM(CASE WHEN event='view' THEN 1 ELSE 0 END) as views,
            SUM(CASE WHEN event='click_call' THEN 1 ELSE 0 END) as calls,
            SUM(CASE WHEN event='click_save_contact' THEN 1 ELSE 0 END) as saves,
            SUM(CASE WHEN event='click_share' THEN 1 ELSE 0 END) as shares,
            SUM(CASE WHEN event LIKE 'click_social_%' THEN 1 ELSE 0 END) as social_clicks,
            COUNT(DISTINCT CASE WHEN session_id IS NOT NULL AND session_id != '' THEN session_id END) as unique_sessions
        ")
            ->groupBy('card_id');

        $leadsAggSub = ContactLead::query()
            ->where('created_at', '>=', $from)
            ->selectRaw('card_id, COUNT(*) as leads')
            ->groupBy('card_id');

        $cardsQuery = Card::query()
            ->with(['user:id,email'])
            ->leftJoinSub($eventsAggSub, 'ev', function ($join) {
                $join->on('ev.card_id', '=', 'cards.id');
            })
            ->leftJoinSub($leadsAggSub, 'ld', function ($join) {
                $join->on('ld.card_id', '=', 'cards.id');
            })
            ->select([
                'cards.id',
                'cards.uid',
                'cards.label',
                'cards.status',
                'cards.user_id',
                'cards.last_scanned_at',
                DB::raw('COALESCE(ev.views, 0) as views'),
                DB::raw('COALESCE(ev.calls, 0) as calls'),
                DB::raw('COALESCE(ev.saves, 0) as saves'),
                DB::raw('COALESCE(ev.shares, 0) as shares'),
                DB::raw('COALESCE(ev.social_clicks, 0) as social_clicks'),
                DB::raw('COALESCE(ev.unique_sessions, 0) as unique_sessions'),
                DB::raw('COALESCE(ld.leads, 0) as leads'),
            ]);

        if ($q !== '') {
            $cardsQuery->where(function ($qq) use ($q) {
                $qq->where('cards.uid', 'like', "%{$q}%")
                    ->orWhere('cards.label', 'like', "%{$q}%")
                    ->orWhereHas('user', function ($uq) use ($q) {
                        $uq->where('email', 'like', "%{$q}%");
                    });
            });
        }

        switch ($sort) {
            case 'unique_sessions':
                $cardsQuery->orderBy('unique_sessions', $dir)
                    ->orderBy('cards.id', 'desc');
                break;

            case 'calls':
                $cardsQuery->orderBy('calls', $dir)
                    ->orderBy('cards.id', 'desc');
                break;

            case 'leads':
                $cardsQuery->orderBy('leads', $dir)
                    ->orderBy('cards.id', 'desc');
                break;

            case 'social_clicks':
                $cardsQuery->orderBy('social_clicks', $dir)
                    ->orderBy('cards.id', 'desc');
                break;

            case 'last_scanned_at':
                $cardsQuery->orderByRaw('cards.last_scanned_at IS NULL')
                    ->orderBy('cards.last_scanned_at', $dir);
                break;

            case 'status':
                $cardsQuery->orderBy('cards.status', $dir)
                    ->orderBy('cards.id', 'desc');
                break;

            case 'created_at':
                $cardsQuery->orderBy('cards.id', $dir);
                break;

            case 'views':
            default:
                $cardsQuery->orderBy('views', $dir)
                    ->orderBy('cards.id', 'desc');
                break;
        }

        $cards = $cardsQuery->paginate(20);

        $idsOnPage = collect($cards->items())
            ->pluck('id')
            ->filter()
            ->values()
            ->all();

        $socialBreakdownByCardId = collect();

        if (!empty($idsOnPage)) {
            $socialBreakdownByCardId = CardEvent::query()
                ->whereIn('card_id', $idsOnPage)
                ->where('created_at', '>=', $from)
                ->where('event', 'like', 'click_social_%')
                ->whereNotNull('social_key')
                ->where('social_key', '!=', '')
                ->selectRaw('card_id, social_key, COUNT(*) as c')
                ->groupBy('card_id', 'social_key')
                ->get()
                ->groupBy('card_id')
                ->map(function ($rows) {
                    return $rows->map(fn($r) => [
                        'social' => $r->social_key,
                        'count' => (int) $r->c,
                    ])->values();
                });
        }

        $items = collect($cards->items())
            ->map(function ($card) use ($socialBreakdownByCardId) {
                return [
                    'uid' => $card->uid,
                    'label' => $card->label,
                    'status' => $card->status,
                    'last_scanned_at' => $card->last_scanned_at,
                    'owner' => [
                        'email' => $card->user?->email,
                    ],
                    'stats' => [
                        'views' => (int) ($card->views ?? 0),
                        'calls' => (int) ($card->calls ?? 0),
                        'saves' => (int) ($card->saves ?? 0),
                        'shares' => (int) ($card->shares ?? 0),
                        'social_clicks' => (int) ($card->social_clicks ?? 0),
                        'unique_sessions' => (int) ($card->unique_sessions ?? 0),
                        'leads' => (int) ($card->leads ?? 0),
                    ],
                    'social_breakdown' => $socialBreakdownByCardId
                        ->get($card->id, collect())
                        ->values(),
                ];
            });

        return [
            'ok' => true,
            'days' => $days,
            'sort' => $sort,
            'dir' => $dir,
            'pagination' => [
                'current_page' => $cards->currentPage(),
                'last_page' => $cards->lastPage(),
                'per_page' => $cards->perPage(),
                'total' => $cards->total(),
            ],
            'cards' => $items,
        ];
    }


    /**
     * GET /api/admin/analytics/cards/{uid}/stats?days=30
     * Подробна статистика за една карта
     */
    public function cardStats(string $uid, int $days = 30): array
    {
        $from = Carbon::now()->subDays(max(1, min($days, 365)));

        $card = Card::query()
            ->with(['user:id,email'])
            ->where('uid', $uid)
            ->firstOrFail();

        $byEvent = CardEvent::query()
            ->where('card_id', $card->id)
            ->where('created_at', '>=', $from)
            ->selectRaw('event, COUNT(*) as c')
            ->groupBy('event')
            ->pluck('c', 'event');

        $uniqueSessions = (int) CardEvent::query()
            ->where('card_id', $card->id)
            ->where('created_at', '>=', $from)
            ->whereNotNull('session_id')
            ->where('session_id', '!=', '')
            ->distinct('session_id')
            ->count('session_id');

        $leads = (int) ContactLead::query()
            ->where('card_id', $card->id)
            ->where('created_at', '>=', $from)
            ->count();

        $viewsByDay = CardEvent::query()
            ->where('card_id', $card->id)
            ->where('created_at', '>=', $from)
            ->where('event', 'view')
            ->selectRaw('DATE(created_at) as d, COUNT(*) as c')
            ->groupByRaw('DATE(created_at)')
            ->orderBy('d')
            ->get();

        $socialClicks = (int) CardEvent::query()
            ->where('card_id', $card->id)
            ->where('created_at', '>=', $from)
            ->where('event', 'like', 'click_social_%')
            ->count();

        $socialBreakdown = CardEvent::query()
            ->where('card_id', $card->id)
            ->where('created_at', '>=', $from)
            ->where('event', 'like', 'click_social_%')
            ->whereNotNull('social_key')
            ->where('social_key', '!=', '')
            ->selectRaw('social_key, COUNT(*) as c')
            ->groupBy('social_key')
            ->orderByDesc('c')
            ->get()
            ->map(fn($r) => [
                'social' => $r->social_key,
                'count' => (int) $r->c,
            ]);

        return [
            'ok' => true,
            'days' => $days,
            'card' => [
                'uid' => $card->uid,
                'label' => $card->label,
                'status' => $card->status,
                'last_scanned_at' => $card->last_scanned_at,
                'owner' => [
                    'email' => $card->user?->email,
                ],
            ],
            'totals' => [
                'views' => (int) ($byEvent['view'] ?? 0),
                'unique_sessions' => $uniqueSessions,
                'click_call' => (int) ($byEvent['click_call'] ?? 0),
                'click_save_contact' => (int) ($byEvent['click_save_contact'] ?? 0),
                'click_share' => (int) ($byEvent['click_share'] ?? 0),
                'click_leave_contact' => (int) ($byEvent['click_leave_contact'] ?? 0),
                'exchange_unlocked' => (int) ($byEvent['exchange_unlocked'] ?? 0),
                'jumplink_prompt_open' => (int) ($byEvent['jumplink_prompt_open'] ?? 0),
                'jumplink_continue' => (int) ($byEvent['jumplink_continue'] ?? 0),
                'social_clicks' => $socialClicks,
                'leads' => $leads,
            ],
            'social' => [
                'breakdown' => $socialBreakdown,
            ],
            'series' => [
                'views_by_day' => $viewsByDay,
            ],
        ];
    }
}
