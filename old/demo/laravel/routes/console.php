<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Init\Photon\VersionedState\SnapshotScheduleRegistrar;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

app(SnapshotScheduleRegistrar::class)->register(
    app(\Illuminate\Console\Scheduling\Schedule::class),
    (array) config('photon.versioned_state.snapshots.schedule', []),
);
