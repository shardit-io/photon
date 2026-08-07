<?php

declare(strict_types=1);

namespace Init\Photon\Profiles\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Init\Photon\VersionedState\ReadOnlyProjection;

class ProfileTemplate extends Model
{
    use HasUuids;
    use ReadOnlyProjection;

    protected $table = 'photon_profile_templates';

    protected $fillable = [
        'slug',
        'locale',
        'family_slug',
        'color_scheme_slug',
        'design_preset_slug',
        'name',
        'summary',
        'structure',
        'copy',
        'meta',
        'position',
    ];

    protected $casts = [
        'structure' => 'array',
        'copy' => 'array',
        'meta' => 'array',
        'position' => 'integer',
    ];

    public function family(): BelongsTo
    {
        return $this->belongsTo(ProfileTemplateFamily::class, 'family_slug', 'slug');
    }

    public function colorScheme(): BelongsTo
    {
        return $this->belongsTo(ProfileColorScheme::class, 'color_scheme_slug', 'slug');
    }

    public function designPreset(): BelongsTo
    {
        return $this->belongsTo(ProfileDesignPreset::class, 'design_preset_slug', 'slug');
    }
}
