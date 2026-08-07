<?php

declare(strict_types=1);

namespace Tests\Fixtures\PhpStan\NoDirectWritesAnywhere;

use Init\Photon\VersionedState\Projector;
use Tests\Fixtures\PhpStan\NoDirectWrites\FixtureModel;

final class AllowedProjector extends Projector
{
    public function persist(FixtureModel $model): void
    {
        $model->save();
        FixtureModel::query()->update(['name' => 'projected']);
    }
}
