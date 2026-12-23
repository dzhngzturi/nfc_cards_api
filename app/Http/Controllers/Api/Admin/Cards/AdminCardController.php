<?php

namespace App\Http\Controllers\Api\Admin\Cards;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Cards\StoreCardRequest;
use App\Http\Requests\Admin\Cards\UpdateCardRequest;
use App\Models\Card;
use App\Models\Profile;
use App\Models\User;
use App\Services\Subscriptions\CardSubscriptionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AdminCardController extends Controller
{
    public function __construct(
        private CardSubscriptionService $subscriptions
    ) {}

    /** GET /api/admin/cards */
    public function index(Request $request)
    {
        $query = Card::query()->with([
            'profile.subscriptions',
            'user.profile',
        ]);

        if ($request->filled('user_id')) {
            $query->where(
                'user_id',
                (int) $request->input('user_id')
            );
        }

        if ($request->filled('search')) {
            $search = $request->input('search');

            $query->where(function ($q) use ($search) {
                $q->where('uid', 'like', "%{$search}%")
                    ->orWhere('label', 'like', "%{$search}%");
            });
        }

        $paginator = $query
            ->orderByDesc('id')
            ->paginate(20);

        $paginator->getCollection()->transform(
            function (Card $card) {
                $card->setAttribute(
                    'subscription_summary',
                    $this->subscriptions->getSummary($card->profile)
                );

                return $card;
            }
        );

        return response()->json($paginator);
    }

    /** Minimal customer selector for staff who may create cards. */
    public function ownerOptions(Request $request): JsonResponse
    {
        $columns = ['id', 'name'];

        // Preserve the existing email label for users permitted to manage clients.
        if ($request->user()->hasPermission('users.manage')) {
            $columns[] = 'email';
        }

        return response()->json(
            User::query()
                ->where('role', 'user')
                ->orderBy('id')
                ->get($columns)
        );
    }

    /** POST /api/admin/cards */
    public function store(StoreCardRequest $request)
    {
        $data = $request->validated();

        $card = DB::transaction(function () use ($data): Card {
            $user = User::with('profile')
                ->findOrFail($data['user_id']);

            $profileId = $data['profile_id']
                ?? $user->profile?->id;

            $this->validateProfileOwnership(
                $profileId,
                $user->id
            );

            $card = new Card();

            $card->user_id = $user->id;
            $card->profile_id = $profileId;
            $card->uid = $data['uid'];
            $card->label = $data['label'] ?? null;
            $card->status = $data['status'] ?? 'inactive';

            $card->save();

            $this->subscriptions
                ->activateIncludedSubscription($card);

            return $card;
        });

        return response()->json(
            $card->load(['profile', 'user.profile']),
            201
        );
    }

    /** PUT /api/admin/cards/{card} */
    public function update(
        UpdateCardRequest $request,
        Card $card
    ) {
        $data = $request->validated();

        $card = DB::transaction(function () use (
            $card,
            $data
        ): Card {
            $lockedCard = $this->lockCard($card->id);

            $targetUserId = (int) (
                $data['user_id'] ?? $lockedCard->user_id
            );

            if (array_key_exists('label', $data)) {
                $lockedCard->label = $data['label'];
            }

            if (array_key_exists('user_id', $data)) {
                $newUser = User::with('profile')
                    ->findOrFail($targetUserId);

                $lockedCard->user_id = $newUser->id;

                if (!array_key_exists('profile_id', $data)) {
                    $lockedCard->profile_id = $newUser->profile?->id;
                }
            }

            if (array_key_exists('profile_id', $data)) {
                $lockedCard->profile_id = $data['profile_id'];
            }

            $this->validateProfileOwnership(
                $lockedCard->profile_id,
                $targetUserId
            );

            if (array_key_exists('status', $data)) {
                $lockedCard->status = $data['status'];
            }

            $shouldActivate = $lockedCard->status === 'active'
                && (
                    $lockedCard->isDirty('status')
                    || $lockedCard->isDirty('profile_id')
                );

            if ($lockedCard->isDirty(['user_id', 'profile_id'])) {
                $lockedCard->last_scanned_at = null;
            }

            $lockedCard->save();

            if ($shouldActivate) {
                $this->subscriptions
                    ->activateIncludedSubscription($lockedCard);
            }

            return $lockedCard;
        });

        return response()->json(
            $card->load(['profile', 'user.profile'])
        );
    }

    /** POST /api/admin/cards/{card}/activate-subscription */
    public function activateSubscription(Card $card)
    {
        $card = DB::transaction(function () use ($card): Card {
            $lockedCard = $this->lockCard($card->id);

            if (
                $lockedCard->status !== 'active'
                || !$lockedCard->profile_id
            ) {
                throw ValidationException::withMessages([
                    'card' => [
                        'Картата трябва да е активна и свързана с профил.',
                    ],
                ]);
            }

            $this->subscriptions
                ->activateIncludedSubscription($lockedCard);

            return $lockedCard;
        });

        return response()->json(
            $card->refresh()->load([
                'profile.subscriptions',
                'user.profile',
            ])
        );
    }

    /** DELETE /api/admin/cards/{card} — deactivate, never physically delete. */
    public function destroy(Card $card)
    {
        DB::transaction(function () use ($card): void {
            $lockedCard = $this->lockCard($card->id);

            $lockedCard->status = 'inactive';
            $lockedCard->save();
        });

        return response()->json([
            'ok' => true,
            'message' => 'Card deactivated',
        ]);
    }

    private function lockCard(int $cardId): Card
    {
        return Card::query()
            ->lockForUpdate()
            ->findOrFail($cardId);
    }

    private function validateProfileOwnership(
        ?int $profileId,
        int $userId
    ): void {
        if ($profileId === null) {
            return;
        }

        $belongsToUser = Profile::query()
            ->whereKey($profileId)
            ->where('user_id', $userId)
            ->exists();

        if (!$belongsToUser) {
            throw ValidationException::withMessages([
                'profile_id' => [
                    'The selected profile does not belong to the selected user.',
                ],
            ]);
        }
    }
}
