<?php

namespace App\Http\Controllers\Api\Cards;

use App\Http\Controllers\Controller;
use App\Models\ContactLead;
use Illuminate\Http\Request;

class ContactLeadController extends Controller
{
    /**
     * GET /api/dashboard/leads
     * Получени контакти за текущия потребител.
     */

    public function index(Request $request)
    {
        $user = $request->user();

        $search = trim((string) $request->query('search', ''));

        $leads = ContactLead::query()
            ->whereHas('profile', function ($query) use ($user) {
                $query->where('user_id', $user->id);
            })
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhereHas('card', function ($cardQuery) use ($search) {
                            $cardQuery
                                ->where('uid', 'like', "%{$search}%")
                                ->orWhere('label', 'like', "%{$search}%");
                        });
                });
            })
            ->with(['card:id,uid,label'])
            ->select([
                'id',
                'card_id',
                'profile_id',
                'name',
                'phone',
                'email',
                'message',
                'source',
                'created_at',
            ])
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return response()->json($leads);
    }


    /**
     * GET /api/dashboard/leads/{lead}
     * Преглед на конкретен получен контакт.
     */
    public function show(Request $request, ContactLead $lead)
    {
        $belongsToUser = $lead->profile()
            ->where('user_id', $request->user()->id)
            ->exists();

        abort_unless($belongsToUser, 404);

        $lead->load('card:id,uid,label');

        return response()->json([
            'id' => $lead->id,
            'name' => $lead->name,
            'phone' => $lead->phone,
            'email' => $lead->email,
            'message' => $lead->message,
            'source' => $lead->source,
            'created_at' => $lead->created_at,
            'card' => $lead->card,
        ]);
    }


    /**
     * DELETE /api/dashboard/leads/{lead}
     */
    public function destroy(Request $request, ContactLead $lead)
    {
        $belongsToUser = $lead->profile()
            ->where('user_id', $request->user()->id)
            ->exists();

        abort_unless($belongsToUser, 404);

        $lead->delete();

        return response()->json([
            'ok' => true,
            'message' => 'Контактът е изтрит успешно.',
        ]);
    }
}
