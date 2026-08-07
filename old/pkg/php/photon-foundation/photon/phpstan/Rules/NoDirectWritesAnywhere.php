<?php

declare(strict_types=1);

namespace Init\Photon\PhpStan\Rules;

use PHPStan\Analyser\Scope;

final class NoDirectWritesAnywhere extends NoDirectWritesInFilament
{
    protected function shouldInspectScope(Scope $scope): bool
    {
        return $scope->isInClass() && ! parent::shouldInspectScope($scope);
    }
}
