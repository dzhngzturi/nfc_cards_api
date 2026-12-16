<?php

namespace App\Http\Controllers\Api\Cards;

use App\Http\Controllers\Controller;
use App\Models\Card;
use App\Models\ContactLead;
use App\Services\Subscriptions\CardSubscriptionService;
use Illuminate\Http\Request;
use App\Mail\LeadSubmittedMail;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log; // Add the missing import for Log

class PublicLeadController extends Controller
{
    /**
     * POST /api/public/cards/{uid}/lead
     */
    public function store(Request $request, string $uid, CardSubscriptionService $subscriptionService)
    {
        $card = Card::where('uid', $uid)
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
            'name'    => 'required|string|max:255',
            'phone'   => 'required|string|max:50',
            'email'   => 'nullable|email|max:255',
            'message' => 'nullable|string|max:1000',
        ]);

        $data['card_id']    = $card->id;
        $data['profile_id'] = $profile->id;   // ← важното
        $data['source']     = 'public_card';
        $data['ip']         = $request->ip();
        $data['user_agent'] = $request->userAgent();

        $lead = ContactLead::create($data);


        if ($profile && $profile->email) {
            try {
                Mail::to($profile->email)->send(
                    new LeadSubmittedMail($lead)
                );
            } catch (\Throwable $e) {
                Log::error('Lead notification email failed', [
                    'lead_id' => $lead->id,
                    'error' => $e->getMessage(),
                ]);
            }
        } else {
            Log::error('Card profile is missing or does not have an email', [
                'card_uid'    => $card->uid,
                'profile_id'  => $card->profile_id,
                'profile'     => $profile,
            ]);
        }

        return response()->json([
            'ok' => true,
            'message' => 'Контактът е записан успешно.',
        ], 201);
    }
}
