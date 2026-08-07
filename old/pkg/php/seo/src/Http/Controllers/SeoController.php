<?php

namespace Init\Seo\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Init\Seo\Models\SeoPage;
use Init\Seo\Services\SeoMetaService;

class SeoController extends Controller
{
    public function __construct(private readonly SeoMetaService $seoMetaService)
    {
    }

    public function page(Request $request): JsonResponse
    {
        $data = $request->validate([
            'path' => ['required', 'string'],
        ]);

        $page = SeoPage::query()->where('path', $data['path'])->first();

        if (! $page) {
            return response()->json([
                'message' => "SEO page with path '{$data['path']}' not found",
            ], 404);
        }

        return response()->json($this->seoMetaService->getEntitySeoData($page));
    }
}
