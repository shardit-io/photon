<?php

use Dotenv\Dotenv;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

$photonPackageOverrideRoot = dirname(__DIR__).'/.pkg-overrides/init-photon';
$photonPackageSourceRoot = dirname(__DIR__).'/pkg/php/photon-foundation/photon';

spl_autoload_register(static function (string $class) use ($photonPackageOverrideRoot, $photonPackageSourceRoot): void {
    $prefixes = [
        'Init\\Photon\\Database\\Seeders\\' => [
            $photonPackageOverrideRoot.'/database/seeders/',
            $photonPackageSourceRoot.'/database/seeders/',
        ],
        'Init\\Photon\\PhpStan\\' => [
            $photonPackageOverrideRoot.'/phpstan/',
            $photonPackageSourceRoot.'/phpstan/',
        ],
        'Init\\Photon\\' => [
            $photonPackageOverrideRoot.'/src/',
            $photonPackageSourceRoot.'/src/',
        ],
    ];

    foreach ($prefixes as $prefix => $directories) {
        if (! str_starts_with($class, $prefix)) {
            continue;
        }

        $relativePath = str_replace('\\', '/', substr($class, strlen($prefix))).'.php';

        foreach ($directories as $directory) {
            $candidate = $directory.$relativePath;

            if (! is_file($candidate)) {
                continue;
            }

            require $candidate;

            return;
        }

        return;
    }
}, prepend: true);

$testingEnvironmentRequested = static function (): bool {
    $argv = $_SERVER['argv'] ?? [];

    foreach ($argv as $argument) {
        if (! is_string($argument) || ! str_starts_with($argument, '--env=')) {
            continue;
        }

        return substr($argument, 6) === 'testing';
    }

    if (($appEnv = getenv('APP_ENV')) !== false && $appEnv === 'testing') {
        return true;
    }

    $script = basename((string) ($argv[0] ?? ''));
    $command = $argv[1] ?? null;

    if ($script === 'artisan' && $command === 'test') {
        return true;
    }

    return in_array($script, ['phpunit', 'pest'], true);
};

if ($testingEnvironmentRequested()) {
    Dotenv::createUnsafeMutable(dirname(__DIR__), '.env.testing')->safeLoad();
}

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo(function (Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return null;
            }

            return route('login');
        });
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (AuthenticationException $e, $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 401);
            }
        });
    })->create();
