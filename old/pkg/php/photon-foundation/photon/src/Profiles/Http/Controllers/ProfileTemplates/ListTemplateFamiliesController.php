<?php

namespace Init\Photon\Profiles\Http\Controllers\ProfileTemplates;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Init\Photon\Profiles\Models\ProfileTemplateFamily;
use Init\Photon\Profiles\ProfileTemplates\PhotonProfileTemplateRegistry;

class ListTemplateFamiliesController extends Controller
{
    public function __invoke(PhotonProfileTemplateRegistry $registry): JsonResponse
    {
        $families = $registry->families()
            ->map(fn (ProfileTemplateFamily $row) => [
                'slug' => $row->slug,
                'name' => $row->name,
                'summary' => $row->summary,
                'meta' => $row->meta,
                'position' => $row->position,
            ])
            ->values();

        return response()->json(['data' => $families]);
    }
}
