<?php

namespace App\Http\Controllers\Api\Inquiries;

use App\Http\Controllers\Controller;
use App\Models\Inquiry;
use Illuminate\Http\Request;

class PublicInquiryController extends Controller
{
    /**
     * POST /api/public/inquiries
     */
   public function store(Request $request)
{
    // ✅ normalize BEFORE validation
    $request->merge([
        'full_name' => is_string($request->input('full_name')) ? trim($request->input('full_name')) : $request->input('full_name'),
        'email'     => is_string($request->input('email')) ? strtolower(trim($request->input('email'))) : $request->input('email'),
        'phone'     => is_string($request->input('phone')) ? trim($request->input('phone')) : $request->input('phone'),
        'message'   => is_string($request->input('message')) ? trim($request->input('message')) : $request->input('message'),
        'business_type' => is_string($request->input('business_type')) ? trim($request->input('business_type')) : $request->input('business_type'),
        'source'    => is_string($request->input('source')) ? trim($request->input('source')) : $request->input('source'),
        'utm_source'   => is_string($request->input('utm_source')) ? trim($request->input('utm_source')) : $request->input('utm_source'),
        'utm_medium'   => is_string($request->input('utm_medium')) ? trim($request->input('utm_medium')) : $request->input('utm_medium'),
        'utm_campaign' => is_string($request->input('utm_campaign')) ? trim($request->input('utm_campaign')) : $request->input('utm_campaign'),
        'referrer'     => is_string($request->input('referrer')) ? trim($request->input('referrer')) : $request->input('referrer'),
    ]);

    $data = $request->validate([
        'full_name'     => 'bail|required|string|max:120',

        // ✅ Option A (recommended): no dns check (по-малко фалшиви проблеми)
        'email'         => 'bail|required|email:rfc|max:190',

        // Ако държиш на dns check, ползвай това вместо горното:
        // 'email'      => 'bail|required|email:rfc,dns|max:190',

        'phone'         => 'bail|required|string|max:40',
        'business_type' => 'nullable|string|max:80',
        'message'       => 'bail|required|string|max:2000',

        'source'        => 'nullable|string|max:32',
        'utm_source'    => 'nullable|string|max:120',
        'utm_medium'    => 'nullable|string|max:120',
        'utm_campaign'  => 'nullable|string|max:120',
        'referrer'      => 'nullable|string|max:255',
    ]);

    // server-side meta
    $data['ip'] = $request->ip();
    $data['user_agent'] = $request->userAgent();
    $data['source'] = $data['source'] ?? 'website';
    $data['referrer'] = $data['referrer'] ?? $request->headers->get('referer');

    // anti-spam: 1 inquiry per 60s per IP
    $recent = Inquiry::query()
        ->where('ip', $data['ip'])
        ->where('created_at', '>=', now()->subSeconds(60))
        ->exists();

    if ($recent) {
        return response()->json([
            'ok' => false,
            'message' => 'Too many requests. Please wait a bit.',
        ], 429);
    }

    $row = Inquiry::create($data);

    return response()->json([
        'ok' => true,
        'id' => $row->id,
    ], 201);
}

}
