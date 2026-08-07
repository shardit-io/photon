<?php

namespace Init\Locations\Commands;

use Illuminate\Console\Command;
use Init\Locations\Actions\DownloadCountryExtractAction;
use Init\Locations\Actions\EnsurePostgisExtensionAction;
use Init\Locations\Actions\EnsureRawSchemaAction;
use Init\Locations\Actions\ImportCountryExtractAction;
use Init\Locations\Actions\InspectCountryExtractAction;
use Init\Locations\Actions\NormalizeCountryLocationsAction;
use Init\Locations\Actions\RebuildLocationHierarchyAction;
use Init\Locations\Actions\UpsertCountryAction;
use Init\Locations\Models\Location;
use Init\Locations\Models\LocationImportRun;
use Init\Locations\Support\CountryProfileRegistry;
use Throwable;

class SyncCountryOsmLocationsCommand extends Command
{
    protected $signature = 'locations:sync-country
        {country=KZ : ISO-3166 alpha-2 country code}
        {--url= : Override OSM extract URL}
        {--path= : Use a local .osm.pbf path and skip remote path inference}
        {--force-download : Always download the extract even if a cached file exists}
        {--prefer-cached : Reuse a cached extract without checking the remote version}
        {--skip-download : Skip download stage}
        {--skip-import : Skip osm2pgsql import stage}
        {--skip-normalize : Skip normalization into locations table}
        {--skip-hierarchy : Skip parent_id hierarchy rebuild}';

    protected $description = 'Download, import and normalize OSM locations for a country';

    public function __construct(
        private readonly CountryProfileRegistry $countryProfileRegistry,
        private readonly EnsurePostgisExtensionAction $ensurePostgisExtension,
        private readonly EnsureRawSchemaAction $ensureRawSchema,
        private readonly UpsertCountryAction $upsertCountry,
        private readonly InspectCountryExtractAction $inspectCountryExtract,
        private readonly DownloadCountryExtractAction $downloadCountryExtract,
        private readonly ImportCountryExtractAction $importCountryExtract,
        private readonly NormalizeCountryLocationsAction $normalizeCountryLocations,
        private readonly RebuildLocationHierarchyAction $rebuildLocationHierarchy,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $countryCode = strtoupper((string) $this->argument('country'));
        $profile = $this->countryProfileRegistry->resolve($countryCode);
        $country = $this->upsertCountry->execute($profile);

        $run = LocationImportRun::query()->create([
            'country_code' => $countryCode,
            'source_url' => $this->option('url') ?: $profile->extractUrl(),
            'raw_schema' => (string) config('locations.raw_schema', 'locations_raw'),
            'raw_prefix' => strtolower($countryCode),
            'status' => 'running',
            'started_at' => now(),
            'meta' => [
                'steps' => [],
            ],
        ]);

        $extractPath = $this->option('path');

        try {
            $this->info(sprintf('Syncing %s locations...', $countryCode));

            $this->ensurePostgisExtension->execute();
            $rawSchema = $this->ensureRawSchema->execute();

            if (! $this->option('skip-download')) {
                $extractPath = $this->resolveExtractPath($profile, $extractPath);
            } elseif (! is_string($extractPath) || $extractPath === '') {
                throw new \RuntimeException('When --skip-download is used, you must pass --path=/path/to/file.osm.pbf');
            }

            if (! $this->option('skip-import')) {
                $this->line('Importing raw OSM tables via osm2pgsql...');
                $rawPrefix = $this->importCountryExtract->execute(
                    countryCode: $countryCode,
                    extractPath: $extractPath,
                    output: function (string $type, string $buffer): void {
                        foreach (preg_split('/\r\n|\r|\n/', $buffer) ?: [] as $line) {
                            $line = trim($line);

                            if ($line === '') {
                                continue;
                            }

                            $this->line($line);
                        }
                    },
                );
                $run->forceFill([
                    'raw_schema' => $rawSchema,
                    'raw_prefix' => $rawPrefix,
                ])->save();
            }

            if (! $this->option('skip-normalize')) {
                $this->line('Normalizing raw locations...');
                $this->normalizeCountryLocations->execute($country, $profile);
            }

            if (! $this->option('skip-hierarchy')) {
                $this->line('Rebuilding location hierarchy...');
                $this->rebuildLocationHierarchy->execute($country, $profile);
            }

            $counts = Location::query()
                ->selectRaw('type, count(*) as aggregate')
                ->where('country_id', $country->getKey())
                ->groupBy('type')
                ->pluck('aggregate', 'type')
                ->all();

            $run->forceFill([
                'extract_path' => $extractPath,
                'status' => 'completed',
                'finished_at' => now(),
                'meta' => [
                    'counts' => $counts,
                ],
            ])->save();

            $this->newLine();
            $this->info('Locations sync completed.');

            foreach ($counts as $type => $count) {
                $this->line(sprintf('  %s: %s', $type, $count));
            }

            return self::SUCCESS;
        } catch (Throwable $e) {
            $run->forceFill([
                'extract_path' => is_string($extractPath) ? $extractPath : null,
                'status' => 'failed',
                'finished_at' => now(),
                'meta' => [
                    'error' => $e->getMessage(),
                ],
            ])->save();

            $this->error($e->getMessage());

            report($e);

            return self::FAILURE;
        }
    }

    private function resolveExtractPath(\Init\Locations\Contracts\CountryLocationProfile $profile, mixed $extractPath): string
    {
        $inspection = $this->inspectCountryExtract->execute(
            profile: $profile,
            url: $this->option('url') ?: null,
            targetPath: is_string($extractPath) && $extractPath !== '' ? $extractPath : null,
        );

        $targetPath = $inspection['target_path'];

        if (! $inspection['exists']) {
            return $this->downloadExtract($profile, $targetPath);
        }

        if ($this->option('force-download')) {
            $this->line(sprintf('Refreshing cached extract at %s (--force-download).', $targetPath));

            return $this->downloadExtract($profile, $targetPath);
        }

        if ($this->option('prefer-cached')) {
            $this->line(sprintf('Using cached extract at %s (--prefer-cached).', $targetPath));

            return $targetPath;
        }

        if ($inspection['is_same_version'] === true || $inspection['has_remote_change'] === false) {
            $basis = $inspection['comparison_basis'] ?? 'remote metadata';
            $this->line(sprintf('Using cached extract at %s (same version by %s).', $targetPath, $basis));

            return $targetPath;
        }

        if ($inspection['has_remote_change'] === true) {
            if ($this->input?->isInteractive()) {
                $refresh = $this->confirm(
                    sprintf('A newer remote extract seems available for %s. Download it now?', $inspection['country_code']),
                    false,
                );

                if ($refresh) {
                    return $this->downloadExtract($profile, $targetPath);
                }
            } else {
                $this->warn(sprintf(
                    'A newer remote extract seems available for %s, but the command is non-interactive. Using cached file. Pass --force-download to refresh.',
                    $inspection['country_code'],
                ));
            }

            $this->line(sprintf('Using cached extract at %s.', $targetPath));

            return $targetPath;
        }

        if ($this->input?->isInteractive()) {
            $refresh = $this->confirm(
                sprintf('A cached extract already exists at %s, but the remote version could not be compared. Download again?', $targetPath),
                false,
            );

            if ($refresh) {
                return $this->downloadExtract($profile, $targetPath);
            }
        } else {
            $this->warn(sprintf(
                'Could not compare the cached extract at %s with the remote version. Using cached file. Pass --force-download to refresh.',
                $targetPath,
            ));
        }

        $this->line(sprintf('Using cached extract at %s.', $targetPath));

        return $targetPath;
    }

    private function downloadExtract(\Init\Locations\Contracts\CountryLocationProfile $profile, string $targetPath): string
    {
        $this->line('Downloading OSM extract...');

        $downloadedPath = $this->downloadCountryExtract->execute(
            profile: $profile,
            url: $this->option('url') ?: null,
            targetPath: $targetPath,
        );

        $this->line(sprintf('Saved extract to %s', $downloadedPath));

        return $downloadedPath;
    }
}
