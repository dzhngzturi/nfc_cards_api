<?php

namespace App\Http\Controllers\Api\Media;

use App\Http\Controllers\Controller;
use App\Services\Media\TemporaryUploadService;
use App\Support\MediaPath;
use Illuminate\Http\Request;

class UploadController extends Controller
{
    public function __construct(
        private readonly TemporaryUploadService $uploads
    ) {}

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

        $upload = $this->uploads->store(
            $data['file'],
            $request->user('sanctum')
        );

        return response()->json([
            'url' => MediaPath::publicPath($upload['path']),
            'path' => $upload['path'],
            'upload_token' => $upload['upload_token'],
            'expires_at' => $upload['expires_at'],
        ], 201);
    }
}
