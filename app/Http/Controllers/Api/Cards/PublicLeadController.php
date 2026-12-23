<?php

namespace App\Http\Controllers\Api\Cards;

use App\Http\Controllers\Controller;
use App\Models\ContactLead;
use App\Services\Cards\PublicCardAccessService;
use Illuminate\Http\Request;
use App\Mail\LeadSubmittedMail;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;

class PublicLeadController extends Controller
{
    /**
     * POST /api/public/cards/{uid}/lead
     */
    public function store(Request $request, string $uid, PublicCardAccessService $access)
    {
        ['card' => $card, 'profile' => $profile] = $access->resolve($uid);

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


        if ($profile->email) {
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
            Log::warning('Card profile does not have an email', [
                'card_uid' => $card->uid,
                'profile_id' => $profile->id,
            ]);
        }

        return response()->json([
            'ok' => true,
            'message' => 'Контактът е записан успешно.',
        ], 201);
    }
}
