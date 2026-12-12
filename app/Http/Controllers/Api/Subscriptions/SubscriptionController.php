<?php

namespace App\Http\Controllers\Api\Subscriptions;

use App\Http\Controllers\Controller;
use App\Services\Subscriptions\CardSubscriptionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SubscriptionController extends Controller
{
    public function show(
        Request $request,
        CardSubscriptionService $subscriptionService
    ): JsonResponse {
        $profile = $request->user()->profile()->first();
        return response()->json($subscriptionService->getSummary($profile));
    }
}
