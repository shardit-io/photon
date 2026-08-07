<?php

declare(strict_types=1);

namespace Init\Photon\Site\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @deprecated Status unclear. SettingsProjector writes to settings_views via SettingsView (ES path),
 *             not to photon_site_settings. This table may be a legacy CRUD surface superseded by ES.
 *             Determine migration path before removing.
 */
class PhotonSiteSetting extends Model
{
    protected $table = 'photon_site_settings';

    protected $primaryKey = 'setting_key';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'setting_key',
        'payload',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
        ];
    }
}
