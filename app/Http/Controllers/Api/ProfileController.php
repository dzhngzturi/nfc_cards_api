<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Profile;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ProfileController extends Controller
{
    // GET /api/profile
    public function show(Request $request)
    {
        $user = $request->user();

        $profile = $user->profile;

        if (! $profile) {
            $profile = Profile::create([
                'user_id'   => $user->id,
                'full_name' => $user->name ?? 'New User',
                'slug'      => Str::slug($user->name ?: 'user') . '-' . $user->id,
            ]);
        }

        return response()->json($profile);
    }

    // PUT /api/profile
    public function update(Request $request)
    {
        $user = $request->user();
        $profile = $user->profile ?? new Profile(['user_id' => $user->id]);

        $data = $request->validate([
            'full_name'       => 'nullable|string|max:255',
            'job_title'       => 'nullable|string|max:255',
            'company'         => 'nullable|string|max:255',
            'avatar_url'      => 'nullable|string|max:255',
            'cover_image_url' => 'nullable|string|max:255',
            'bio'             => 'nullable|string',
            'phone'           => 'nullable|string|max:50',
            'email'           => 'nullable|email|max:255',
            'website'         => 'nullable|string|max:255',
            'social_links'    => 'nullable|array',
            'mode'            => 'nullable|in:standard,direct,connect,jumplink',
            'jumplink_url'    => 'nullable|string|max:255',
            'is_public'       => 'nullable|boolean',
        ]);

        // slug ако липсва и имаме име
        if (! $profile->slug && ! empty($data['full_name'])) {
            $profile->slug = Str::slug($data['full_name']) . '-' . $user->id;
        }

        $profile->fill($data);
        $profile->save();

        return response()->json($profile);
    }
}
