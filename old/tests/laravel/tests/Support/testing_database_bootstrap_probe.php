<?php

declare(strict_types=1);
use Illuminate\Contracts\Console\Kernel;

$_SERVER['argv'] = ['artisan', 'test'];

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

echo json_encode([
    'env' => $app->environment(),
    'host' => $app['config']->get('database.connections.pgsql.host'),
    'database' => $app['config']->get('database.connections.pgsql.database'),
    'schema' => $app['config']->get('database.connections.pgsql.search_path'),
    'db_schema' => getenv('DB_SCHEMA') ?: null,
    'test_db_schema' => getenv('TEST_DB_SCHEMA') ?: null,
    'scope_token' => getenv('PHOTON_TEST_SCOPE_TOKEN') ?: null,
], JSON_THROW_ON_ERROR);
