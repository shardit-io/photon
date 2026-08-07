<?php
require __DIR__.'/vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$migration = require database_path('migrations/2026_06_01_000000_create_profile_branches_table.php');
// wait, the migration is 2026_06_02_000000_add_parent_to_website_profiles_table.php
$migration = require database_path('migrations/2026_06_02_000000_add_parent_to_website_profiles_table.php');

$migration->down();
echo "Down 1 done\n";
$migration->down();
echo "Down 2 done\n";
