<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\CardSubscriptionService;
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
