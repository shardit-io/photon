<?php

declare(strict_types=1);

$autoloaders = [
    dirname(__DIR__).'/vendor/autoload.php',
    dirname(__DIR__).'/../publication/vendor/autoload.php',
    '/workspace/pkgphp/publication-foundation/publication/vendor/autoload.php',
];

foreach ($autoloaders as $autoloader) {
    if (is_file($autoloader)) {
        require_once $autoloader;
        break;
    }
}

spl_autoload_register(static function (string $class): void {
    $prefixes = [
        'Init\\PublicationVectorIndexing\\Tests\\' => __DIR__.'/',
        'Init\\PublicationVectorIndexing\\' => dirname(__DIR__).'/src/',
        'Init\\VectorIndexing\\' => dirname(__DIR__).'/../../infra/vector-indexing/src/',
        'Init\\Qdrant\\' => dirname(__DIR__).'/../../infra/qdrant/src/',
    ];

    foreach ($prefixes as $prefix => $baseDir) {
        if (! str_starts_with($class, $prefix)) {
            continue;
        }

        $relative = substr($class, strlen($prefix));
        $path = $baseDir.str_replace('\\', '/', $relative).'.php';

        if (is_file($path)) {
            require_once $path;
        }
    }
});

if (! class_exists(\Orchestra\Testbench\TestCase::class)) {
    throw new RuntimeException('Unable to locate an autoloader for publication-vector-indexing tests.');
}
