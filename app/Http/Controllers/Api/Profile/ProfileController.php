<?php

namespace App\Http\Controllers\Api\Profile;

use App\Http\Controllers\Controller;
use App\Models\Profile;
use App\Services\Media\ImageOptimizationService;
use App\Support\MediaPath;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProfileController extends Controller
{
    public function __construct(
        private ImageOptimizationService $imageOptimization
    ) {}

    private function ensureProfile($user): Profile
    {
        $name = $user->name ?? 'New User';

        return Profile::firstOrCreate(
            ['user_id' => $user->id],
            [
                'full_name'       => $name,
                'slug'            => Str::slug($name ?: 'user') . '-' . $user->id,
                'avatar_position' => 50,
                'cover_position'  => 50,
                'mode'            => 'standard',
                'is_public'        => true,
            ]
        );
    }

    // GET /api/profile
    public function show(Request $request)
    {
        $user = $request->user();
        $profile = $this->ensureProfile($user);

        return response()->json($profile);
    }

    // PUT /api/profile
    public function update(Request $request)
    {
        $user = $request->user();
        $profile = $this->ensureProfile($user);

        $data = $request->validate([
            'full_name'        => 'sometimes|required|string|max:255',
            'job_title'        => 'nullable|string|max:255',
            'company'          => 'nullable|string|max:255',

            'bio'              => 'nullable|string',
            'phone'            => 'nullable|string|max:50',
            'email'            => 'nullable|email|max:255',
            'website' => 'nullable|url:http,https|max:255',

            'social_links'   => 'nullable|array',
            'social_links.*' => 'nullable|string|max:500',

            // позиции 0–100
            'avatar_position'  => 'nullable|numeric|min:0|max:100',
            'cover_position'   => 'nullable|numeric|min:0|max:100',

            // ✅ MODE: direct е махнат → exchange
            'mode'             => 'sometimes|required|in:standard,exchange,connect,jumplink',

            // jumplink
            'jumplink_url' => 'nullable|url:http,https|max:255',

            'is_public'        => 'sometimes|required|boolean',
        ]);

        // clamp + cast
        if (array_key_exists('avatar_position', $data)) {
            $data['avatar_position'] = max(0, min(100, (float) $data['avatar_position']));
        }
        if (array_key_exists('cover_position', $data)) {
            $data['cover_position'] = max(0, min(100, (float) $data['cover_position']));
        }

        // slug ако липсва и имаме име
        if (!$profile->slug && !empty($data['full_name'])) {
            $profile->slug = Str::slug($data['full_name']) . '-' . $user->id;
        }

        // ако сменим mode на не-jumplink → чистим jumplink_url (по желание)
        if (isset($data['mode']) && $data['mode'] !== 'jumplink') {
            $data['jumplink_url'] = null;
        }

        $profile->fill($data);
        $profile->save();

        return response()->json($profile);
    }

    // POST /api/profile/avatar

    public function uploadAvatar(Request $request)
    {
        $user = $request->user();
        $profile = $this->ensureProfile($user);

        $data = $request->validate([
            'avatar' => 'required|image|mimes:jpg,jpeg,png,webp|max:5120',
            'position' => 'nullable|numeric|min:0|max:100',
        ]);

        $path = $this->imageOptimization->store(
            file: $request->file('avatar'),
            folder: 'avatars',
            preset: 'avatar',
            field: 'avatar'
        );

        $oldPath = $profile->avatar_url;

        $profile->avatar_url = $path;
        $profile->avatar_position = isset($data['position'])
            ? (float) $data['position']
            : 50;

        try {
            $profile->save();
        } catch (\Throwable $e) {
            Storage::disk('public')->delete($path);
            throw $e;
        }

        if (
            $oldPath &&
            str_starts_with($oldPath, 'avatars/') &&
            $oldPath !== $path
        ) {
            Storage::disk('public')->delete($oldPath);
        }

        return response()->json([
            'ok' => true,
            'avatar_url' => MediaPath::publicPath($path),
            'profile' => $profile,
        ]);
    }

    // DELETE /api/profile/avatar

    public function deleteAvatar(Request $request)
    {
        $user = $request->user();
        $profile = $user->profile()->first();

        if (!$profile) {
            return response()->json([
                'ok' => true,
                'profile' => null,
            ]);
        }

        $oldPath = $profile->avatar_url;

        $profile->avatar_url = null;
        $profile->avatar_position = 50;
        $profile->save();

        if (
            $oldPath &&
            str_starts_with($oldPath, 'avatars/')
        ) {
            Storage::disk('public')->delete($oldPath);
        }

        return response()->json([
            'ok' => true,
            'profile' => $profile,
        ]);
    }


    // POST /api/profile/cover

    public function uploadCover(Request $request)
    {
        $user = $request->user();
        $profile = $this->ensureProfile($user);

        $data = $request->validate([
            'cover' => 'required|image|mimes:jpg,jpeg,png,webp|max:5120',
            'position' => 'nullable|numeric|min:0|max:100',
        ]);

        $path = $this->imageOptimization->store(
            file: $request->file('cover'),
            folder: 'covers',
            preset: 'cover',
            field: 'cover'
        );

        $oldPath = $profile->cover_image_url;

        $profile->cover_image_url = $path;
        $profile->cover_position = isset($data['position'])
            ? (float) $data['position']
            : 50;

        try {
            $profile->save();
        } catch (\Throwable $e) {
            Storage::disk('public')->delete($path);
            throw $e;
        }

        if (
            $oldPath &&
            str_starts_with($oldPath, 'covers/') &&
            $oldPath !== $path
        ) {
            Storage::disk('public')->delete($oldPath);
        }

        return response()->json([
            'ok' => true,
            'cover_image_url' => MediaPath::publicPath($path),
            'profile' => $profile,
        ]);
    }


    // DELETE /api/profile/cover

    public function deleteCover(Request $request)
    {
        $user = $request->user();
        $profile = $user->profile()->first();

        if (!$profile) {
            return response()->json([
                'ok' => true,
                'profile' => null,
            ]);
        }

        $oldPath = $profile->cover_image_url;

        $profile->cover_image_url = null;
        $profile->cover_position = 50;
        $profile->save();

        if (
            $oldPath &&
            str_starts_with($oldPath, 'covers/')
        ) {
            Storage::disk('public')->delete($oldPath);
        }

        return response()->json([
            'ok' => true,
            'profile' => $profile,
        ]);
    }
}
