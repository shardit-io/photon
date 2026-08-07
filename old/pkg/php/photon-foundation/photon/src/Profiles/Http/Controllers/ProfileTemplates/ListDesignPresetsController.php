<?php

namespace Init\Photon\Profiles\Http\Controllers\ProfileTemplates;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Init\Photon\Profiles\Models\ProfileDesignPreset;
use Init\Photon\Profiles\ProfileTemplates\PhotonProfileTemplateRegistry;

class ListDesignPresetsController extends Controller
{
    public function __invoke(PhotonProfileTemplateRegistry $registry): JsonResponse
    {
        $presets = $registry->designPresets()
            ->map(fn (ProfileDesignPreset $row) => [
                'slug' => $row->slug,
                'name' => $row->name,
                'tokens' => $row->tokens,
                'meta' => $row->meta,
                'position' => $row->position,
            ])
            ->values();

        return response()->json(['data' => $presets]);
    }
}
