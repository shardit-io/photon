<?php

namespace Init\Photon\Profiles\Http\Controllers\ProfileTemplates;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Init\Photon\Profiles\Models\ProfileColorScheme;
use Init\Photon\Profiles\ProfileTemplates\PhotonProfileTemplateRegistry;

class ListColorSchemesController extends Controller
{
    public function __invoke(PhotonProfileTemplateRegistry $registry): JsonResponse
    {
        $schemes = $registry->colorSchemes()
            ->map(fn (ProfileColorScheme $row) => [
                'slug' => $row->slug,
                'name' => $row->name,
                'tokens' => $row->tokens,
                'meta' => $row->meta,
                'position' => $row->position,
            ])
            ->values();

        return response()->json(['data' => $schemes]);
    }
}
