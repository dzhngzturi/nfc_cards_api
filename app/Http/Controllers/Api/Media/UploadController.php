<?php

namespace App\Http\Controllers\Api\Media;

use App\Http\Controllers\Controller;
use App\Services\Media\ImageOptimizationService;
use App\Support\MediaPath;
use Illuminate\Http\Request;

class UploadController extends Controller
{
    public function __construct(
        private ImageOptimizationService $images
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

        $path = $this->images->store(
            $data['file'],
            'uploads/tmp',
            'temporary'
        );

        return response()->json([
            'url' => MediaPath::publicPath($path),
            'path' => $path,
        ], 201);
    }
}
