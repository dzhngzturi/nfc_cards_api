<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\AdminPermissions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminStaffController extends Controller
{
    private function staff(User $user): void
    {
        abort_unless($user->role === 'admin', 403);
    }

    public function index()
    {
        return response()->json(['staff' => User::where('role', 'admin')->orderBy('id')->get(['id', 'name', 'email', 'role', 'permissions', 'is_active', 'created_at']), 'available_permissions' => AdminPermissions::ALL]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:12', 'max:72'],
            'permissions' => ['present', 'array', 'list'],
            'permissions.*' => ['required', 'string', 'distinct', Rule::in(AdminPermissions::ALL)],
            'role' => ['prohibited'],
            'is_active' => ['prohibited'],
        ]);
        $user = DB::transaction(function () use ($data) {
            $user = User::create(['name' => $data['name'], 'email' => $data['email'], 'password' => $data['password'], 'role' => 'admin']);
            $user->forceFill(['permissions' => $data['permissions']])->save();
            return $user->refresh();
        });
        return response()->json(['staff' => $user], 201);
    }

    public function update(Request $request, User $user)
    {
        $this->staff($user);
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'role' => ['prohibited'],
            'permissions' => ['prohibited'],
            'is_active' => ['prohibited'],
            'password' => ['prohibited'],
        ]);
        $user->update($data);
        return response()->json(['staff' => $user->refresh()]);
    }

    public function permissions(Request $request, User $user)
    {
        $this->staff($user);
        $data = $request->validate(['permissions' => ['present', 'array', 'list'], 'permissions.*' => ['required', 'string', 'distinct', Rule::in(AdminPermissions::ALL)]]);
        $user->forceFill(['permissions' => $data['permissions']])->save();
        return response()->json(['staff' => $user->refresh()]);
    }

    public function status(Request $request, User $user)
    {
        $this->staff($user);
        $data = $request->validate(['is_active' => ['required', 'boolean']]);
        DB::transaction(function () use ($user, $data) {
            $user->forceFill(['is_active' => $data['is_active']])->save();
            if (!$user->is_active) {
                $user->tokens()->delete();
            }
        });
        return response()->json(['staff' => $user->refresh()]);
    }

    public function destroy(User $user)
    {
        $this->staff($user);
        DB::transaction(function () use ($user) {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $this->staff($user);
            abort_if($user->is_active, 409, 'Disable the account first.');
            abort_if($user->cards()->exists() || $user->orders()->exists(), 409, 'Account has linked records.');
            foreach (['orders' => ['confirmed_by_admin_id', 'payment_recorded_by_admin_id'], 'subscription_payments' => ['confirmed_by'], 'subscription_notifications' => ['read_by']] as $table => $columns) {
                foreach ($columns as $column) {
                    abort_if(DB::table($table)->where($column, $user->id)->exists(), 409, 'Account has administrative history.');
                }
            }
            abort_if(DB::table('subscriptions')->whereIn('profile_id', $user->profile()->select('id'))->exists(), 409, 'Account has subscriptions.');
            $user->tokens()->delete();
            $user->delete();
        });
        return response()->json(['message' => 'Staff deleted']);
    }
}
