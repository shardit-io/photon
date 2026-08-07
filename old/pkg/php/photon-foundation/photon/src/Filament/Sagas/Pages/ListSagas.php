<?php

declare(strict_types=1);

namespace Init\Photon\Filament\Sagas\Pages;

use Filament\Resources\Pages\ListRecords;
use Init\Photon\Filament\Sagas\SagaMonitorResource;

final class ListSagas extends ListRecords
{
    protected static string $resource = SagaMonitorResource::class;
}
