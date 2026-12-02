<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Card;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use App\Services\CardSubscriptionService;
use Illuminate\Support\Facades\DB;

class AdminCardController extends Controller
{
    public function __construct(private CardSubscriptionService $subscriptions) {}

    /** GET /api/admin/cards */
    public function index(Request $request)
    {
        $query = Card::query()->with([
            'profile.subscriptions',
            'user.profile',
        ]);

        if ($request->filled('user_id')) {
            $query->where('user_id', (int) $request->input('user_id'));
        }

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('uid', 'like', "%{$search}%")
                    ->orWhere('label', 'like', "%{$search}%");
            });
        }

        $paginator = $query->orderByDesc('id')->paginate(20);
        $paginator->getCollection()->transform(function (Card $card) {
            $card->setAttribute('subscription_summary', $this->subscriptions->getSummary($card->profile));
            return $card;
        });
        return response()->json($paginator);
    }

    /** POST /api/admin/cards */
    public function store(Request $request)
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'profile_id' => [
                'nullable',
                'integer',
                Rule::exists('profiles', 'id')->where('user_id', $request->input('user_id')),
            ],
            'uid' => ['required', 'string', 'max:190', 'unique:cards,uid'],
            'label' => ['nullable', 'string', 'max:190'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
        ]);

        $user = User::with('profile')->findOrFail($data['user_id']);

        $card = new Card();
        $card->user_id = $user->id;
        $card->profile_id = $data['profile_id'] ?? $user->profile?->id;
        $card->uid = $data['uid'];
        $card->label = $data['label'] ?? null;
        $card->status = $data['status'] ?? 'inactive';

        DB::transaction(function () use ($card) {
            $card->save();
            $this->subscriptions->activateIncludedSubscription($card);
        });

        return response()->json($card->load(['profile', 'user.profile']), 201);
    }

    /** PUT /api/admin/cards/{card} */
    public function update(Request $request, Card $card)
    {
        $data = $request->validate([
            // The physical NFC/QR card already contains this UID: never change it.
            'uid' => ['prohibited'],
            'label' => ['nullable', 'string', 'max:190'],
            'user_id' => ['sometimes', 'integer', 'exists:users,id'],
            'profile_id' => ['nullable', 'integer', 'exists:profiles,id'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
        ]);

        $targetUserId = (int) ($data['user_id'] ?? $card->user_id);

        if (!empty($data['profile_id'])) {
            $profileBelongsToUser = Profile::query()
                ->whereKey($data['profile_id'])
                ->where('user_id', $targetUserId)
                ->exists();

            if (!$profileBelongsToUser) {
                throw ValidationException::withMessages([
                    'profile_id' => [
                        'The selected profile does not belong to the selected user.',
                    ],
                ]);
            }
        }

        if (array_key_exists('label', $data)) {
            $card->label = $data['label'];
        }

        if (array_key_exists('user_id', $data)) {
            $newUser = User::with('profile')->findOrFail($targetUserId);
            $card->user_id = $newUser->id;

            if (!array_key_exists('profile_id', $data)) {
                $card->profile_id = $newUser->profile?->id;
            }
        }

        if (array_key_exists('profile_id', $data)) {
            $card->profile_id = $data['profile_id'];
        }

        if (array_key_exists('status', $data)) {
            $card->status = $data['status'];
        }

        DB::transaction(function () use ($card) {
            $shouldActivate = $card->status === 'active'
                && ($card->isDirty('status') || $card->isDirty('profile_id'));

            $card->save();

            if ($shouldActivate) {
                $this->subscriptions->activateIncludedSubscription($card);
            }
        });

        return response()->json($card->load(['profile', 'user.profile']));
    }

    /** POST /api/admin/cards/{card}/activate-subscription */
    public function activateSubscription(Card $card)
    {
        DB::transaction(function () use ($card) {
            $lockedCard = Card::query()->lockForUpdate()->findOrFail($card->id);

            if ($lockedCard->status !== 'active' || !$lockedCard->profile_id) {
                throw ValidationException::withMessages([
                    'card' => ['Картата трябва да е активна и свързана с профил.'],
                ]);
            }

            $this->subscriptions->activateIncludedSubscription($lockedCard);
        });

        return response()->json($card->refresh()->load(['profile.subscriptions', 'user.profile']));
    }

    /** DELETE /api/admin/cards/{card} — deactivate, never physically delete. */
    public function destroy(Card $card)
    {
        $card->status = 'inactive';
        $card->save();

        return response()->json([
            'ok' => true,
            'message' => 'Card deactivated',
        ]);
    }
}
