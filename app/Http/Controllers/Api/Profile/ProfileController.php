<?php

namespace App\Http\Controllers\Api\Profile;

use App\Http\Controllers\Controller;
use App\Http\Requests\Profile\ProfileImageRequest;
use App\Http\Requests\Profile\UpdateProfileRequest;
use App\Http\Requests\Profile\UploadAvatarRequest;
use App\Http\Requests\Profile\UploadCoverRequest;
use App\Services\Profile\ProfileMediaService;
use App\Services\Profile\ProfileMediaType;
use App\Services\Profile\ProfileService;
use App\Support\MediaPath;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    public function __construct(
        private readonly ProfileService $profiles,
        private readonly ProfileMediaService $media
    ) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json($this->profiles->ensure($request->user()));
    }

    public function update(UpdateProfileRequest $request): JsonResponse
    {
        return response()->json(
            $this->profiles->update($request->user(), $request->validated())
        );
    }

    public function uploadAvatar(UploadAvatarRequest $request): JsonResponse
    {
        return $this->upload($request, ProfileMediaType::Avatar);
    }

    public function deleteAvatar(Request $request): JsonResponse
    {
        return $this->deleteImage($request, ProfileMediaType::Avatar);
    }

    public function uploadCover(UploadCoverRequest $request): JsonResponse
    {
        return $this->upload($request, ProfileMediaType::Cover);
    }

    public function deleteCover(Request $request): JsonResponse
    {
        return $this->deleteImage($request, ProfileMediaType::Cover);
    }

    private function upload(ProfileImageRequest $request, ProfileMediaType $type): JsonResponse
    {
        $profile = $this->media->replace(
            $request->user(),
            $type,
            $request->file($type->value),
            $request->validated('position')
        );

        return response()->json([
            'ok' => true,
            $type->pathAttribute() => MediaPath::publicPath($profile->getAttribute($type->pathAttribute())),
            'profile' => $profile,
        ]);
    }

    private function deleteImage(Request $request, ProfileMediaType $type): JsonResponse
    {
        return response()->json([
            'ok' => true,
            'profile' => $this->media->remove($request->user(), $type),
        ]);
    }
}
