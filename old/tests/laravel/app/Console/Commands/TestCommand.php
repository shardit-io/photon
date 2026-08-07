<?php

namespace App\Console\Commands;

use NunoMaduro\Collision\Adapters\Laravel\Commands\TestCommand as BaseTestCommand;
use RuntimeException;
use Symfony\Component\Process\Exception\ProcessSignaledException;
use Symfony\Component\Process\Process;

class TestCommand extends BaseTestCommand
{
    public function handle()
    {
        if (! $this->shouldShardPestRun()) {
            return parent::handle();
        }

        $options = array_slice($_SERVER['argv'], $this->option('without-tty') ? 3 : 2);

        $this->clearEnv();

        foreach ($this->pestShards() as $paths) {
            $process = (new Process(
                array_merge($this->binary(), $this->phpunitArguments(array_merge($options, $paths))),
                null,
                $this->phpunitEnvironmentVariables(),
            ))->setTimeout(null);

            try {
                $process->setTty(! $this->option('without-tty'));
            } catch (RuntimeException) {
                // Fall back to plain pipes when TTY support is unavailable.
            }

            try {
                $exitCode = $process->run(function ($type, $line): void {
                    $this->output->write($line);
                });
            } catch (ProcessSignaledException $e) {
                if (extension_loaded('pcntl') && $e->getSignal() !== SIGINT) {
                    throw $e;
                }

                return 1;
            }

            if ($exitCode !== 0) {
                return $exitCode;
            }
        }

        return 0;
    }

    private function shouldShardPestRun(): bool
    {
        if (! $this->usingPest()) {
            return false;
        }

        if ($this->option('parallel') || $this->option('coverage') || $this->option('profile')) {
            return false;
        }

        $options = array_slice($_SERVER['argv'], $this->option('without-tty') ? 3 : 2);

        foreach ($options as $option) {
            if (! is_string($option)) {
                return false;
            }

            if ($option === '--compact' || $option === '--without-tty' || $option === '--ansi' || $option === '--no-ansi') {
                continue;
            }

            if (str_starts_with($option, '--env=')) {
                continue;
            }

            return false;
        }

        return true;
    }

    /**
     * @return array<int, array<int, string>>
     */
    private function pestShards(): array
    {
        $shards = [];

        foreach ($this->discoverTestFiles() as $relativePath) {
            $shards[$this->shardKeyFor($relativePath)][] = $relativePath;
        }

        ksort($shards, SORT_NATURAL);

        foreach ($shards as &$paths) {
            sort($paths, SORT_NATURAL);
        }

        unset($paths);

        return array_values($shards);
    }

    /**
     * @return array<int, string>
     */
    private function discoverTestFiles(): array
    {
        $files = [];

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(base_path('tests'), \FilesystemIterator::SKIP_DOTS),
        );

        foreach ($iterator as $fileInfo) {
            if (! $fileInfo->isFile()) {
                continue;
            }

            $pathname = $fileInfo->getPathname();

            if (! str_ends_with($pathname, 'Test.php') && ! str_ends_with($pathname, '_test.php')) {
                continue;
            }

            $files[] = str_replace(base_path().DIRECTORY_SEPARATOR, '', $pathname);
        }

        sort($files, SORT_NATURAL);

        return $files;
    }

    private function shardKeyFor(string $relativePath): string
    {
        $parts = explode('/', $relativePath);

        if (($parts[1] ?? null) === 'Unit') {
            return 'tests/Unit';
        }

        if (($parts[2] ?? null) !== 'Photon') {
            return isset($parts[3]) ? implode('/', array_slice($parts, 0, 3)) : $relativePath;
        }

        if (($parts[3] ?? null) === 'VersionedState') {
            if (isset($parts[5])) {
                return implode('/', array_slice($parts, 0, 5));
            }

            return 'tests/Feature/Photon/VersionedState/__root__';
        }

        if (! isset($parts[4])) {
            return $relativePath;
        }

        return str_ends_with($parts[4], '.php')
            ? 'tests/Feature/Photon/__root__'
            : implode('/', array_slice($parts, 0, 4));
    }
}
