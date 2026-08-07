<?php

namespace Init\Photon\Profiles\ProfileTemplates;

use Illuminate\Support\Collection;
use Init\Photon\Profiles\Models\ProfileColorScheme;
use Init\Photon\Profiles\Models\ProfileDesignPreset;
use Init\Photon\Profiles\Models\ProfileTemplate;
use Init\Photon\Profiles\Models\ProfileTemplateFamily;

class PhotonProfileTemplateRegistry
{
    public function templates(?string $locale = null): Collection
    {
        $query = ProfileTemplate::query()->orderBy('position')->orderBy('slug');

        if ($locale !== null) {
            $query->whereIn('locale', [$locale, '*']);
        }

        return $query->get();
    }

    public function template(string $slug, ?string $locale = null): ?ProfileTemplate
    {
        $query = ProfileTemplate::query()->where('slug', $slug);

        if ($locale !== null) {
            $query->whereIn('locale', [$locale, '*'])
                ->orderByRaw('CASE WHEN locale = ? THEN 0 ELSE 1 END', [$locale]);
        }

        return $query->first();
    }

    public function families(): Collection
    {
        return ProfileTemplateFamily::query()->orderBy('position')->orderBy('slug')->get();
    }

    public function colorSchemes(): Collection
    {
        return ProfileColorScheme::query()->orderBy('position')->orderBy('slug')->get();
    }

    public function designPresets(): Collection
    {
        return ProfileDesignPreset::query()->orderBy('position')->orderBy('slug')->get();
    }
}
