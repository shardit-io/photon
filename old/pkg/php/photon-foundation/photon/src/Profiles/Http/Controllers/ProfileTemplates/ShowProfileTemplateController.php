<?php

namespace Init\Photon\Profiles\Http\Controllers\ProfileTemplates;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Init\Photon\Profiles\ProfileTemplates\PhotonProfileTemplateRegistry;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class ShowProfileTemplateController extends Controller
{
    public function __invoke(
        Request $request,
        string $slug,
        PhotonProfileTemplateRegistry $registry,
    ): JsonResponse {
        $locale = $request->query('locale');
        $locale = is_string($locale) && $locale !== '' ? $locale : null;

        $template = $registry->template($slug, $locale);

        if ($template === null) {
            throw new NotFoundHttpException("Profile template [{$slug}] not found.");
        }

        return response()->json([
            'data' => [
                'slug' => $template->slug,
                'locale' => $template->locale,
                'family_slug' => $template->family_slug,
                'color_scheme_slug' => $template->color_scheme_slug,
                'design_preset_slug' => $template->design_preset_slug,
                'name' => $template->name,
                'summary' => $template->summary,
                'structure' => $template->structure,
                'copy' => $template->copy,
                'meta' => $template->meta,
                'position' => $template->position,
            ],
        ]);
    }
}
