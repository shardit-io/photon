<?php

declare(strict_types=1);

namespace Tests\Fixtures\PhpStan\NoDirectWritesAnywhere;

use Tests\Fixtures\PhpStan\NoDirectWrites\FixtureModel;

final class BadService
{
    public function persist(FixtureModel $model): void
    {
        $model->save();
        FixtureModel::query()->update(['name' => 'bad']);
        FixtureModel::create(['name' => 'bad']);
    }
}
