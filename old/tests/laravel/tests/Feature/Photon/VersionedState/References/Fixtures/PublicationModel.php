<?php

declare(strict_types=1);

namespace Tests\Feature\Photon\VersionedState\References\Fixtures;

use Illuminate\Database\Eloquent\Model;

final class PublicationModel extends Model
{
    protected $table = 'test_publication_models';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    public $timestamps = true;
}
