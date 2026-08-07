<?php

namespace Init\PublicationSeo\Database\Seeders;

use Init\Core\Database\PackageSeeder;

class RootSeeder extends PackageSeeder
{
    public static function dependencies(): array
    {
        return ['init/seo', 'init/publication'];
    }

    public function run(): void
    {
        $this->call([
            DefaultPublicationSeoTemplatesSeeder::class,
        ]);
    }
}
