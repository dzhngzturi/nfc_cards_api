<?php

namespace App\Http\Controllers\Api\Site;

use App\Http\Controllers\Controller;
use App\Models\SiteSection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PublicSiteController extends Controller
{
    private const PAGES = [
        'home',
        'qr-digitalcard',
        'qr-menu',
        'google-reviews',
    ];

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'page_key' => [
                'sometimes',
                'string',
                Rule::in(self::PAGES),
            ],
        ]);

        $page = $data['page_key'] ?? 'home';

        return response()->json(
            SiteSection::query()
                ->where('page_key', $page)
                ->where('is_active', true)
                ->orderBy('position')
                ->orderBy('id')
                ->get([
                    'key',
                    'title',
                    'type',
                    'content',
                    'settings',
                    'position',
                ])
        );
    }
}
