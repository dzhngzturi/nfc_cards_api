<?php

namespace App\Http\Controllers\Api\Admin\Site;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use App\Support\MediaPath;
use App\Services\Media\ImageOptimizationService;

class AdminSiteMediaController extends Controller
{
    public function __construct(
        private ImageOptimizationService $images
    ) {}


    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'purpose' => [
                'sometimes',
                'string',
                'in:site,category,product',
            ],
            'file' => [
                'required',
                'file',
                'mimes:jpg,jpeg,png,webp,mp4,webm',
                'max:51200',
            ],
        ]);

        $file = $data['file'];
        $mime = $file->getMimeType();
        $purpose = $data['purpose'] ?? 'site';

        $types = [
            'image/jpeg' => ['image', 'jpg'],
            'image/png' => ['image', 'png'],
            'image/webp' => ['image', 'webp'],
            'video/mp4' => ['video', 'mp4'],
            'video/webm' => ['video', 'webm'],
        ];

        if (!isset($types[$mime])) {
            throw ValidationException::withMessages([
                'file' => 'Unsupported media type.',
            ]);
        }

        [$type, $extension] = $types[$mime];

        if ($purpose !== 'site') {
            if ($type !== 'image') {
                throw ValidationException::withMessages([
                    'file' => 'Only images are allowed for products and categories.',
                ]);
            }

            if ($file->getSize() > 5 * 1024 * 1024) {
                throw ValidationException::withMessages([
                    'file' => 'Image must not exceed 5 MB.',
                ]);
            }
        }

        $folder = match ($purpose) {
            'category' => 'categories',
            'product' => 'products',
            default => $type === 'image'
                ? 'site-media/images'
                : 'site-media/videos',
        };

        if ($type === 'image') {
            $path = $this->images->store(
                $file,
                $folder,
                $purpose
            );

            $mime = 'image/webp';
        } else {
            $filename = Str::uuid() . '.' . $extension;

            $path = $file->storeAs(
                $folder,
                $filename,
                'public'
            );
        }

        if ($path === false) {
            return response()->json([
                'message' => 'Media upload failed.',
            ], 500);
        }

        return response()->json([
            'url' => MediaPath::publicPath($path),
            'path' => $path,
            'type' => $type,
            'mime' => $mime,
        ], 201);
    }
}
