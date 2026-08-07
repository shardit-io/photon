<?php

declare(strict_types=1);

namespace Tests\Feature\VersionedState\Generator;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Init\FixtureLegacy\RootServiceProvider;
use Init\Photon\VersionedState\Migration\LegacyImporter;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\TestCase;

final class MakeLegacyImporterCommandTest extends TestCase
{
    private string $packageRoot;

    /** @var null|callable(string):void */
    private $autoload = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->packageRoot = sys_get_temp_dir().'/photon-legacy-importer-package-'.bin2hex(random_bytes(6));
        mkdir($this->packageRoot.'/src', 0777, true);
        mkdir($this->packageRoot.'/tests', 0777, true);

        file_put_contents($this->packageRoot.'/composer.json', <<<'JSON'
{
    "name": "init/fixture-legacy",
    "autoload": {
        "psr-4": {
            "Init\\FixtureLegacy\\": "src/"
        }
    },
    "autoload-dev": {
        "psr-4": {
            "FixtureLegacyTests\\": "tests/"
        }
    },
    "extra": {
        "laravel": {
            "providers": [
                "Init\\FixtureLegacy\\RootServiceProvider"
            ]
        }
    }
}
JSON);

        file_put_contents($this->packageRoot.'/src/RootServiceProvider.php', <<<'PHP'
<?php

declare(strict_types=1);

namespace Init\FixtureLegacy;

use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

final class RootServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('fixture-legacy');
    }
}
PHP);
    }

    protected function tearDown(): void
    {
        if ($this->autoload !== null) {
            spl_autoload_unregister($this->autoload);
        }

        if (! Schema::hasTable('migrations')) {
            Schema::create('migrations', function (Blueprint $table): void {
                $table->id();
                $table->string('migration');
                $table->integer('batch');
            });
        }

        $this->cleanupDirectory($this->packageRoot);

        parent::tearDown();
    }

    public function test_command_rejects_invalid_names_without_writing_files(): void
    {
        $this->artisan('photon:make:legacy-importer', [
            'name' => 'bad-name',
            '--package-root' => $this->packageRoot,
        ])->assertExitCode(1);

        self::assertDirectoryDoesNotExist($this->generatedRoot('bad-name'));
        self::assertStringNotContainsString(
            'hasCommand(',
            (string) file_get_contents($this->providerPath()),
        );
    }

    public function test_command_is_atomic_when_any_target_path_already_exists(): void
    {
        $commandPath = $this->generatedRoot('CollisionImporter').'/ImportLegacyCollisionImportersCommand.php';
        mkdir(dirname($commandPath), 0777, true);
        file_put_contents($commandPath, '<?php // collision');
        $providerBefore = (string) file_get_contents($this->providerPath());

        $this->artisan('photon:make:legacy-importer', [
            'name' => 'CollisionImporter',
            '--tests' => true,
            '--package-root' => $this->packageRoot,
        ])->assertExitCode(1);

        self::assertFileExists($commandPath);
        self::assertFileDoesNotExist(
            $this->generatedTestRoot('CollisionImporter').'/ImportLegacyCollisionImportersCommandTest.php',
        );
        self::assertSame($providerBefore, (string) file_get_contents($this->providerPath()));
    }

    public function test_command_generates_into_the_owning_package_and_registers_the_command(): void
    {
        $this->artisan('photon:make:legacy-importer', [
            'name' => 'FixtureImporter',
            '--tests' => true,
            '--package-root' => $this->packageRoot,
        ])->assertExitCode(0);

        $commandPath = $this->generatedRoot('FixtureImporter').'/ImportLegacyFixtureImportersCommand.php';
        $testPath = $this->generatedTestRoot('FixtureImporter').'/ImportLegacyFixtureImportersCommandTest.php';
        $commandClass = 'Init\\FixtureLegacy\\Generated\\LegacyImporters\\FixtureImporter\\ImportLegacyFixtureImportersCommand';

        self::assertFileExists($commandPath);
        self::assertFileExists($testPath);
        self::assertStringContainsString('legacy_fixture_importers', (string) file_get_contents($commandPath));
        self::assertStringContainsString('legacy.fixture_importers', (string) file_get_contents($commandPath));
        self::assertStringContainsString(
            'use Init\\FixtureLegacy\\Generated\\LegacyImporters\\FixtureImporter\\ImportLegacyFixtureImportersCommand;',
            (string) file_get_contents($this->providerPath()),
        );
        self::assertStringContainsString(
            '->hasCommand(ImportLegacyFixtureImportersCommand::class)',
            (string) file_get_contents($this->providerPath()),
        );

        $this->registerFixtureAutoloader();

        self::assertTrue(class_exists($commandClass));

        $command = new $commandClass;

        self::assertInstanceOf(LegacyImporter::class, $command);
        self::assertSame('fixture-importers:import-legacy', $command->getName());
        self::assertTrue($command->getDefinition()->hasOption('json'));
        self::assertTrue($command->getDefinition()->hasOption('batch'));

        $this->refreshApplication();
        $this->app->register(RootServiceProvider::class);

        self::assertArrayHasKey('fixture-importers:import-legacy', Artisan::all());
    }

    public function test_json_mode_returns_machine_readable_success_and_collision_payloads(): void
    {
        $success = $this->runJsonCommand('photon:make:legacy-importer', [
            'name' => 'JsonFixtureImporter',
            '--json' => true,
            '--package-root' => $this->packageRoot,
        ]);

        self::assertSame(0, $success['code']);
        self::assertSame('generated', $success['payload']['status'] ?? null);
        self::assertSame('JsonFixtureImporter', $success['payload']['importer'] ?? null);
        self::assertSame($this->packageRoot, $success['payload']['packageRoot'] ?? null);
        self::assertSame('Init\\FixtureLegacy\\RootServiceProvider', $success['payload']['provider'] ?? null);
        self::assertNotEmpty($success['payload']['files'] ?? []);

        $collision = $this->runJsonCommand('photon:make:legacy-importer', [
            'name' => 'JsonFixtureImporter',
            '--json' => true,
            '--package-root' => $this->packageRoot,
        ]);

        self::assertSame(1, $collision['code']);
        self::assertSame('Generation blocked by existing files.', $collision['payload']['error'] ?? null);
        self::assertNotEmpty($collision['payload']['collisions'] ?? []);
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array{code:int,payload:array<string, mixed>}
     */
    private function runJsonCommand(string $command, array $arguments): array
    {
        $output = new BufferedOutput;
        $code = $this->app['Illuminate\Contracts\Console\Kernel']->call($command, $arguments, $output);
        $payload = json_decode(trim($output->fetch()), true, flags: JSON_THROW_ON_ERROR);

        return [
            'code' => $code,
            'payload' => is_array($payload) ? $payload : [],
        ];
    }

    private function generatedRoot(string $importer): string
    {
        return $this->packageRoot.'/src/Generated/LegacyImporters/'.$importer;
    }

    private function generatedTestRoot(string $importer): string
    {
        return $this->packageRoot.'/tests/Feature/Generated/LegacyImporters/'.$importer;
    }

    private function providerPath(): string
    {
        return $this->packageRoot.'/src/RootServiceProvider.php';
    }

    private function registerFixtureAutoloader(): void
    {
        if ($this->autoload !== null) {
            return;
        }

        $packageRoot = $this->packageRoot;

        $this->autoload = static function (string $class) use ($packageRoot): void {
            $prefixes = [
                'Init\\FixtureLegacy\\' => $packageRoot.'/src/',
                'FixtureLegacyTests\\' => $packageRoot.'/tests/',
            ];

            foreach ($prefixes as $prefix => $baseDir) {
                if (! str_starts_with($class, $prefix)) {
                    continue;
                }

                $relativeClass = substr($class, strlen($prefix));
                $path = $baseDir.str_replace('\\', '/', $relativeClass).'.php';

                if (is_file($path)) {
                    require_once $path;

                    return;
                }
            }
        };

        spl_autoload_register($this->autoload);
    }

    private function cleanupDirectory(string $directory): void
    {
        if (! is_dir($directory)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($iterator as $path) {
            $path->isDir() ? rmdir($path->getPathname()) : unlink($path->getPathname());
        }

        rmdir($directory);
    }
}
