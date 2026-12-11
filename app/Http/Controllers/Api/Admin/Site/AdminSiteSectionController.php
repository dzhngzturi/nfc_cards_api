<?php

namespace App\Http\Controllers\Api\Admin\Site;

use App\Http\Controllers\Controller;
use App\Models\SiteSection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use App\Http\Requests\Admin\Site\SaveSiteSectionRequest;
use App\Services\Site\SiteSectionService;

class AdminSiteSectionController extends Controller
{
    public function __construct(
        private readonly SiteSectionService $sections
    ) {}

    private const PAGES = [
        'home',
        'qr-digitalcard',
        'qr-menu',
        'google-reviews',
    ];

    private function page(Request $request): string
    {
        $page = $request->query('page_key', 'home');

        validator(
            ['page_key' => $page],
            ['page_key' => ['required', Rule::in(config('site.pages'))]]
        )->validate();

        return $page;
    }

    private function ensurePage(
        SiteSection $section,
        string $page
    ): void {
        abort_unless($section->page_key === $page, 404);
    }

    public function index(Request $request): JsonResponse
    {
        $page = $this->page($request);

        return response()->json(
            SiteSection::where('page_key', $page)
                ->orderBy('position')
                ->orderBy('id')
                ->get()
        );
    }

    public function trashed(Request $request): JsonResponse
    {
        $page = $this->page($request);

        return response()->json(
            SiteSection::onlyTrashed()
                ->where('page_key', $page)
                ->orderByDesc('deleted_at')
                ->get()
        );
    }

    public function store(SaveSiteSectionRequest $request): JsonResponse
    {
        $page = $this->page($request);

        $section = $this->sections->create(
            $request->validated(),
            $page
        );

        return response()->json($section, 201);
    }

    public function show(
        Request $request,
        SiteSection $siteSection
    ): JsonResponse {
        $this->ensurePage($siteSection, $this->page($request));

        return response()->json($siteSection);
    }

    public function update(
        SaveSiteSectionRequest $request,
        SiteSection $siteSection
    ): JsonResponse {
        $this->ensurePage($siteSection, $this->page($request));

        $section = $this->sections->update(
            $siteSection,
            $request->validated()
        );

        return response()->json($section);
    }


    public function destroy(
        Request $request,
        SiteSection $siteSection
    ): JsonResponse {
        $this->ensurePage($siteSection, $this->page($request));

        $this->sections->delete($siteSection);

        return response()->json([
            'message' => 'Секцията е преместена в кошчето.',
        ]);
    }



    public function restore(
        Request $request,
        int $id
    ): JsonResponse {
        $section = $this->sections->restore(
            $id,
            $this->page($request)
        );

        return response()->json($section);
    }


    public function duplicate(
        Request $request,
        SiteSection $siteSection
    ): JsonResponse {
        $page = $this->page($request);

        $this->ensurePage($siteSection, $page);

        $copy = $this->sections->duplicate($siteSection, $page);

        return response()->json($copy, 201);
    }

    public function reorder(Request $request): JsonResponse
    {
        $page = $this->page($request);

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('site_sections', 'id')
                    ->where('page_key', $page)
                    ->whereNull('deleted_at'),
            ],
        ]);

        $current = SiteSection::where('page_key', $page)
            ->pluck('id')
            ->map(fn($id) => (int) $id)
            ->sort()
            ->values()
            ->all();

        $submitted = collect($data['ids'])
            ->map(fn($id) => (int) $id)
            ->sort()
            ->values()
            ->all();

        if ($current !== $submitted) {
            throw ValidationException::withMessages([
                'ids' => 'Изпрати всички секции на избраната страница точно веднъж.',
            ]);
        }

        $this->sections->reorder($data['ids'], $page);

        return response()->json(
            SiteSection::where('page_key', $page)
                ->orderBy('position')
                ->orderBy('id')
                ->get()
        );
    }
}
