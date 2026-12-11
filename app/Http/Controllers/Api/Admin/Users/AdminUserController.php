<?php

namespace App\Http\Controllers\Api\Admin\Users;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Users\StoreUserRequest;
use App\Http\Requests\Admin\Users\UpdateUserRequest;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class AdminUserController extends Controller
{
    public function index()
    {
        $users = User::where('role', 'user')->orderBy('id', 'asc')
            ->get(['id', 'name', 'email', 'role', 'created_at']);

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

    public function destroy(Request $request, User $user)
    {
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

        $user->delete();

        return response()->json([
            'message' => 'User deleted',
        ]);
    }
}
