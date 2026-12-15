<?php

namespace App\Http\Controllers\Api\Media;

use App\Http\Controllers\Controller;
use App\Support\MediaPath;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class UploadController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'file' => [
                'required',
                'file',
                'mimes:png,jpg,jpeg,webp',
                'max:5120',
            ],
        ]);

        $file = $data['file'];

        $mime = $file->getMimeType();

        $extensions = [
            'image/png' => 'png',
            'image/jpeg' => 'jpg',
            'image/webp' => 'webp',
        ];

        if (!isset($extensions[$mime])) {
            return response()->json([
                'message' => 'Unsupported image type.',
            ], 422);
        }

        $name = Str::uuid()->toString()
            . '.' . $extensions[$mime];

        $path = $file->storeAs(
            'uploads/tmp',
            $name,
            'public'
        );

        if ($path === false) {
            return response()->json([
                'message' => 'Upload failed.',
            ], 500);
        }

        return response()->json([
            'url' => MediaPath::publicPath($path),
            'path' => $path,
        ], 201);
    }
}
