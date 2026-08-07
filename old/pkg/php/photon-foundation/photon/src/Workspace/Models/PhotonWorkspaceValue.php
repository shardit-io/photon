<?php

namespace Init\Photon\Workspace\Models;

use Illuminate\Database\Eloquent\Model;

class PhotonWorkspaceValue extends Model
{
    protected $table = 'photon_workspace_values';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
        ];
    }
}
