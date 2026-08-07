<?php

namespace Init\Locations\Actions;

use Illuminate\Support\Facades\DB;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

class ImportCountryExtractAction
{
    public function execute(string $countryCode, string $extractPath, ?callable $output = null): string
    {
        if (! is_file($extractPath)) {
            throw new RuntimeException(sprintf('OSM extract not found at "%s".', $extractPath));
        }

        $schema = (string) config('locations.raw_schema', 'locations_raw');
        $prefix = $this->rawPrefix($countryCode);
        $binary = $this->resolveBinary();
        $connection = config('database.connections.' . config('database.default'));

        if (! is_array($connection) || ($connection['driver'] ?? null) !== 'pgsql') {
            throw new RuntimeException('locations import requires the pgsql connection as default database.');
        }

        $this->dropExistingTables($schema, $prefix);

        $command = [
            $binary,
            '--create',
            '--slim',
            '--drop',
            '--latlong',
            '--hstore-all',
            '--schema',
            $schema,
            '--prefix',
            $prefix,
            '--database',
            (string) $connection['database'],
            '--host',
            (string) ($connection['host'] ?? '127.0.0.1'),
            '--port',
            (string) ($connection['port'] ?? '5432'),
            '--user',
            (string) ($connection['username'] ?? ''),
            '--cache',
            (string) config('locations.osm2pgsql.cache', 1024),
        ];

        foreach ((array) config('locations.osm2pgsql.extra_args', []) as $arg) {
            if (is_string($arg) && $arg !== '') {
                $command[] = $arg;
            }
        }

        $command[] = $extractPath;

        $process = new Process(
            $command,
            null,
            array_filter([
                'PGPASSWORD' => (string) ($connection['password'] ?? ''),
            ], fn (?string $value): bool => $value !== null && $value !== '')
        );

        $process->setTimeout(null);
        $process->run(function (string $type, string $buffer) use ($output): void {
            if ($output !== null) {
                $output($type, $buffer);
            }
        });

        if (! $process->isSuccessful()) {
            throw new RuntimeException(trim($process->getErrorOutput() ?: $process->getOutput() ?: 'osm2pgsql import failed.'));
        }

        return $prefix;
    }

    private function resolveBinary(): string
    {
        $configured = (string) config('locations.binaries.osm2pgsql', 'osm2pgsql');
        $finder = new ExecutableFinder();
        $resolved = $finder->find($configured);

        if ($resolved === null) {
            throw new RuntimeException(sprintf('Unable to find osm2pgsql binary "%s".', $configured));
        }

        return $resolved;
    }

    private function rawPrefix(string $countryCode): string
    {
        return strtolower(trim($countryCode));
    }

    private function dropExistingTables(string $schema, string $prefix): void
    {
        foreach (['point', 'line', 'polygon', 'roads', 'nodes', 'ways', 'rels'] as $suffix) {
            foreach ($this->rawTableCandidates($prefix, $suffix) as $table) {
                DB::statement(sprintf(
                    'DROP TABLE IF EXISTS %s.%s CASCADE',
                    $this->quoteIdentifier($schema),
                    $this->quoteIdentifier($table),
                ));
            }
        }
    }

    /**
     * @return list<string>
     */
    private function rawTableCandidates(string $prefix, string $suffix): array
    {
        return array_values(array_unique([
            $prefix . '_' . $suffix,
            $prefix . '__' . $suffix,
        ]));
    }

    private function quoteIdentifier(string $value): string
    {
        return '"' . str_replace('"', '""', $value) . '"';
    }
}
