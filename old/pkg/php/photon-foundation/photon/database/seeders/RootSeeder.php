<?php

namespace Init\Photon\Database\Seeders;

use Init\Core\Database\PackageSeeder;
use Init\Photon\Profiles\ProfileTemplates\Seeders\PhotonProfileTemplateSeeder;

class RootSeeder extends PackageSeeder
{
    public function run(): void
    {
        $this->call([
            PhotonProfileTemplateSeeder::class,
            DefaultPhotonProfileSeeder::class,
        ]);
    }
}
