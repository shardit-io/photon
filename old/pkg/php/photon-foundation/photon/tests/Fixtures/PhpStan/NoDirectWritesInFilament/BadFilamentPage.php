<?php

declare(strict_types=1);

namespace Tests\Fixtures\PhpStan\NoDirectWritesInFilament\Filament;

use Tests\Fixtures\PhpStan\NoDirectWrites\FixtureModel;

final class BadFilamentPage
{
    public function persist(FixtureModel $model): void
    {
        $model->save();
    }
}
