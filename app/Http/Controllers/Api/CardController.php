<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Card;
use Illuminate\Http\Request;

class CardController extends Controller
{
    // GET /api/cards – всички карти на логнатия user
    public function index(Request $request)
    {
        $user = $request->user();

        $cards = Card::where('user_id', $user->id)
            ->with('profile')
            ->orderBy('id', 'desc')
            ->get();

        return response()->json($cards);
    }

    // POST /api/cards – създаване на карта
    public function store(Request $request)
    {
        $user = $request->user();

        $data = $request->validate([
            'uid'        => 'required|string|max:255|unique:cards,uid',
            'label'      => 'nullable|string|max:255',
            'profile_id' => 'nullable|exists:profiles,id',
            'status'     => 'nullable|in:active,inactive',
        ]);

        // ако profile_id не е подаден – ползваме профила на user-а
        if (empty($data['profile_id']) && $user->profile) {
            $data['profile_id'] = $user->profile->id;
        }

        $data['user_id'] = $user->id;
        $data['status'] = $data['status'] ?? 'active';

        $card = Card::create($data);

        return response()->json($card, 201);
    }

    // GET /api/cards/{card}
    public function show(Request $request, Card $card)
    {
        $this->authorizeCard($request, $card);

        $card->load('profile');

        return response()->json($card);
    }

    // PUT /api/cards/{card}
    public function update(Request $request, Card $card)
    {
        $this->authorizeCard($request, $card);

        $data = $request->validate([
            'label'      => 'nullable|string|max:255',
            'profile_id' => 'nullable|exists:profiles,id',
            'status'     => 'nullable|in:active,inactive',
        ]);

        $card->fill($data);
        $card->save();

        return response()->json($card);
    }

    // DELETE /api/cards/{card}
    public function destroy(Request $request, Card $card)
    {
        $this->authorizeCard($request, $card);

        $card->delete();

        return response()->json(['message' => 'Deleted']);
    }

    // ПУБЛИЧЕН endpoint – сканиране по UID
    // GET /api/public/cards/{uid}
    public function scan(string $uid)
    {
        $card = Card::where('uid', $uid)
            ->where('status', 'active')
            ->with('profile')
            ->firstOrFail();

        $card->last_scanned_at = now();
        $card->save();

        return response()->json([
            'card'    => [
                'id'    => $card->id,
                'uid'   => $card->uid,
                'label' => $card->label,
            ],
            'profile' => $card->profile,
        ]);
    }

    // малък helper за авторизация
    protected function authorizeCard(Request $request, Card $card): void
    {
        if ($card->user_id !== $request->user()->id) {
            abort(403, 'Forbidden');
        }
    }
}
