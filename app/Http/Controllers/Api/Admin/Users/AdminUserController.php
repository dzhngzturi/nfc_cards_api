<?php

namespace App\Http\Controllers\Api\Admin\Users;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Users\StoreUserRequest;
use App\Http\Requests\Admin\Users\UpdateUserRequest;
use App\Http\Requests\Admin\Users\UpdateUserStatusRequest;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use App\Models\ContactLead;
use App\Models\Profile;
use App\Models\Subscription;
use Illuminate\Support\Facades\DB;

class AdminUserController extends Controller
{
    public function index()
    {
        $users = User::where('role', 'user')->orderBy('id', 'asc')
            ->get(['id', 'name', 'email', 'role', 'is_active', 'created_at']);

        return response()->json([
            'users' => $users,
        ]);
    }

    public function store(StoreUserRequest $request)
    {
        $data = $request->validated();

        $generatedPassword = null;

        if (empty($data['password'])) {
            $generatedPassword = Str::random(20);
            $data['password'] = $generatedPassword;
        }

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
            'role' => 'user',
        ]);

        return response()->json([
            'user' => $user,
            'temporary_password' => $generatedPassword,
        ], 201);
    }

    public function update(UpdateUserRequest $request, User $user)
    {
        if ($user->isAdmin()) {
            return response()->json([
                'message' => 'Administrator accounts cannot be modified here.',
            ], 403);
        }

        $data = $request->validated();

        $user->update($data);

        return response()->json($user);
    }

    public function status(UpdateUserStatusRequest $request, User $user)
    {
        $data = $request->validated();

        $user = DB::transaction(function () use ($user, $data) {
            $user = User::query()
                ->lockForUpdate()
                ->findOrFail($user->id);

            abort_unless($user->role === 'user', 403);

            $user->forceFill([
                'is_active' => $data['is_active'],
            ])->save();

            if (! $user->is_active) {
                $user->tokens()->delete();
            }

            return $user->refresh();
        });

        return response()->json(['user' => $user]);
    }

    public function destroy(Request $request, User $user)
    {
        return DB::transaction(function () use ($request, $user) {
            $user = User::query()
                ->lockForUpdate()
                ->findOrFail($user->id);

            if ($user->id === $request->user()->id) {
                return response()->json([
                    'message' => 'You cannot delete your own account.',
                ], 403);
            }

            if ($user->isAdmin()) {
                return response()->json([
                    'message' => 'Administrator accounts cannot be deleted here.',
                ], 403);
            }

            if ($user->cards()->exists()) {
                return response()->json([
                    'message' => 'User has assigned NFC cards. Unassign or transfer them before deleting the account.',
                ], 409);
            }

            if ($user->orders()->exists()) {
                return response()->json([
                    'message' => 'User has order history and cannot be deleted.',
                ], 409);
            }

            $profileIds = Profile::query()
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->pluck('id');

            if (Subscription::query()
                ->whereIn('profile_id', $profileIds)
                ->exists()
            ) {
                return response()->json([
                    'message' => 'User has subscription history and cannot be deleted.',
                ], 409);
            }

            if (ContactLead::query()
                ->whereIn('profile_id', $profileIds)
                ->exists()
            ) {
                return response()->json([
                    'message' => 'User has saved contacts and cannot be deleted.',
                ], 409);
            }

            $user->tokens()->delete();

            $user->delete();

            return response()->json([
                'message' => 'User deleted',
            ]);
        });
    }
}
