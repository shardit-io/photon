<?php

declare(strict_types=1);

namespace Init\Photon\Filament\Releases;

interface HandlesThreeWayMergeSubmission
{
    /**
     * @param  array<string, string>  $fieldSelections
     * @param  array<string, mixed>  $state
     */
    public function submitThreeWayMerge(array $fieldSelections, array $state): void;
}
