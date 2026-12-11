<?php

namespace App\Http\Controllers\Api\Admin\Analytics;

use App\Http\Controllers\Controller;
use App\Services\Analytics\AdminAnalyticsService;
use Illuminate\Http\Request;

class AdminAnalyticsController extends Controller
{
    public function __construct(
        private readonly AdminAnalyticsService $analytics
    ) {}

    /**
     * GET /api/admin/analytics/overview?days=30
     */
    public function overview(Request $request)
    {
        $days = (int) $request->query('days', 30);

        return response()->json(
            $this->analytics->overview($days)
        );
    }

    /**
     * GET /api/admin/analytics/cards?days=30&q=
     */
    public function cards(Request $request)
    {
        $days = (int) $request->query('days', 30);
        $q = (string) $request->query('q', '');
        $sort = (string) $request->query('sort', 'views');
        $dir = (string) $request->query('dir', 'desc');

        return response()->json(
            $this->analytics->cards(
                $days,
                $q,
                $sort,
                $dir
            )
        );
    }

    /**
     * GET /api/admin/analytics/cards/{uid}/stats?days=30
     */
    public function cardStats(Request $request, string $uid)
    {
        $days = (int) $request->query('days', 30);

        return response()->json(
            $this->analytics->cardStats($uid, $days)
        );
    }
}
