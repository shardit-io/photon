<?php

namespace Init\Photon\Profiles\Http\Controllers\ProfileTemplates;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Init\Photon\Profiles\Models\ProfileTemplate;
use Init\Photon\Profiles\ProfileTemplates\PhotonProfileTemplateRegistry;

class ListProfileTemplatesController extends Controller
{
    public function __invoke(Request $request, PhotonProfileTemplateRegistry $registry): JsonResponse
    {
        $locale = $request->query('locale');
        $locale = is_string($locale) && $locale !== '' ? $locale : null;

        $templates = $registry->templates($locale)
            ->map(fn (ProfileTemplate $tpl) => [
                'slug' => $tpl->slug,
                'locale' => $tpl->locale,
                'family_slug' => $tpl->family_slug,
                'color_scheme_slug' => $tpl->color_scheme_slug,
                'design_preset_slug' => $tpl->design_preset_slug,
                'name' => $tpl->name,
                'summary' => $tpl->summary,
                'structure' => $tpl->structure,
                'copy' => $tpl->copy,
                'meta' => $tpl->meta,
                'position' => $tpl->position,
            ])
            ->values();

        return response()->json(['data' => $templates]);
    }
}
