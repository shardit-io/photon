<?php

declare(strict_types=1);

namespace Init\Photon\CodeGeneration\Aggregates;

use Illuminate\Support\Str;

final class GeneratedAggregateRegistryEditor
{
    public function baseContents(): string
    {
        return <<<'PHP'
<?php

declare(strict_types=1);

return [];
PHP;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function load(string $path): array
    {
        if (! is_file($path)) {
            return [];
        }

        $definitions = require $path;

        if (! is_array($definitions)) {
            return [];
        }

        $normalized = [];

        foreach ($definitions as $aggregate => $definition) {
            if (! is_array($definition)) {
                continue;
            }

            $aggregateName = is_string($aggregate) && $aggregate !== ''
                ? $aggregate
                : $this->inferAggregateName($definition);

            if ($aggregateName === null) {
                continue;
            }

            $normalized[$aggregateName] = $this->normalizeDefinition($aggregateName, $definition);
        }

        ksort($normalized);

        return $normalized;
    }

    /**
     * @param  array<string, array<string, mixed>>  $definitions
     * @param  array<string, mixed>  $definition
     * @return array<string, array<string, mixed>>
     */
    public function upsert(array $definitions, string $aggregate, array $definition): array
    {
        $definitions[$aggregate] = $this->normalizeDefinition($aggregate, $definition);
        ksort($definitions);

        return $definitions;
    }

    /**
     * @param  array<string, array<string, mixed>>  $definitions
     */
    public function export(array $definitions): string
    {
        return "<?php\n\ndeclare(strict_types=1);\n\nreturn ".var_export($this->stripInternalKeys($definitions), true).";\n";
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return array<string, mixed>
     */
    private function normalizeDefinition(string $aggregate, array $definition): array
    {
        $aggregateType = is_string($definition['aggregate_type'] ?? null) && $definition['aggregate_type'] !== ''
            ? $definition['aggregate_type']
            : Str::snake($aggregate);
        $baseNamespace = 'Init\\Photon\\Generated\\'.$aggregate;
        $draftAware = is_array($definition['draft_aware'] ?? null)
            ? $definition['draft_aware']
            : [];
        $events = is_array($definition['events'] ?? null)
            ? $definition['events']
            : [];
        $sourceShape = $this->isLegacyFlatDefinition($definition, $draftAware, $events)
            ? 'legacy_flat'
            : 'rich';

        $normalized = [
            '__source_shape' => $sourceShape,
            'aggregate_type' => $aggregateType,
            'aggregate' => $this->stringOrDefault($definition['aggregate'] ?? null, $baseNamespace.'\\'.$aggregate.'Aggregate'),
            'projection' => $this->stringOrDefault(
                $definition['projection'] ?? $draftAware['projection'] ?? null,
                $baseNamespace.'\\'.$aggregate.'Projection',
            ),
            'resource' => $this->stringOrDefault($definition['resource'] ?? null, $baseNamespace.'\\Filament\\'.$aggregate.'Resource'),
            'events' => [
                'created' => $this->stringOrDefault(
                    $events['created'] ?? $definition['created_event'] ?? null,
                    $baseNamespace.'\\Events\\'.$aggregate.'Created',
                ),
                'updated' => $this->stringOrDefault(
                    $events['updated'] ?? $definition['updated_event'] ?? null,
                    $baseNamespace.'\\Events\\'.$aggregate.'Updated',
                ),
                'deleted' => $this->stringOrDefault(
                    $events['deleted'] ?? $definition['deleted_event'] ?? null,
                    $baseNamespace.'\\Events\\'.$aggregate.'Deleted',
                ),
                'corrected' => $this->stringOrDefault(
                    $events['corrected'] ?? $definition['corrected_event'] ?? null,
                    $baseNamespace.'\\Events\\'.$aggregate.'Corrected',
                ),
            ],
            'command' => $this->stringOrDefault($definition['command'] ?? null, $baseNamespace.'\\'.$aggregate.'Command'),
            'handler' => $this->stringOrDefault($definition['handler'] ?? null, $baseNamespace.'\\'.$aggregate.'CommandHandler'),
            'projector' => $this->stringOrDefault($definition['projector'] ?? null, $baseNamespace.'\\'.$aggregate.'Projector'),
            'draft_aware' => [
                'table' => $this->stringOrDefault($draftAware['table'] ?? null, Str::plural($aggregateType)),
                'primary_key' => $this->stringOrDefault($draftAware['primary_key'] ?? null, 'id'),
                'draft_fields' => is_array($draftAware['draft_fields'] ?? null)
                    ? $draftAware['draft_fields']
                    : [
                        'payload' => 'draft_payload',
                        'aggregate_version' => 'draft_aggregate_version',
                        'base_event_id' => 'draft_base_event_id',
                        'stale_since' => 'draft_stale_since',
                    ],
            ],
        ];

        foreach ([
            'release_preview_driver',
            'release_publish_driver',
            'merge_surface_provider',
            'draft_lock_on_release_conflict',
        ] as $key) {
            if (array_key_exists($key, $draftAware)) {
                $normalized['draft_aware'][$key] = $draftAware[$key];
            }
        }

        $upcasters = [];

        foreach (($definition['upcasters'] ?? []) as $upcaster) {
            if (! is_array($upcaster)) {
                continue;
            }

            $class = $upcaster['class'] ?? null;
            $event = $upcaster['event'] ?? null;
            $fromVersion = $upcaster['from_version'] ?? null;

            if (! is_string($class) || $class === '' || ! is_string($event) || $event === '' || ! is_int($fromVersion)) {
                continue;
            }

            $upcasters[] = [
                'class' => $class,
                'event' => $event,
                'from_version' => $fromVersion,
            ];
        }

        if ($upcasters !== []) {
            $normalized['upcasters'] = $upcasters;
        }

        $saga = $definition['saga'] ?? null;
        if (is_array($saga) && is_string($saga['workflow'] ?? null) && $saga['workflow'] !== '') {
            $normalized['saga'] = [
                'workflow' => $saga['workflow'],
                'starts_on_event' => is_string($saga['starts_on_event'] ?? null)
                    ? $saga['starts_on_event']
                    : null,
            ];
        }

        return $normalized;
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private function inferAggregateName(array $definition): ?string
    {
        $candidate = $definition['aggregate'] ?? $definition['projection'] ?? $definition['command'] ?? null;

        if (! is_string($candidate) || $candidate === '') {
            return null;
        }

        $short = Str::afterLast($candidate, '\\');

        return (string) Str::of($short)
            ->beforeLast('Aggregate')
            ->beforeLast('Projection')
            ->beforeLast('Command');
    }

    private function stringOrDefault(mixed $value, string $default): string
    {
        return is_string($value) && $value !== ''
            ? $value
            : $default;
    }

    private function stringOrNull(mixed $value): ?string
    {
        return is_string($value) && $value !== ''
            ? $value
            : null;
    }

    /**
     * @param  array<string, mixed>  $definition
     * @param  array<string, mixed>  $draftAware
     * @param  array<string, mixed>  $events
     */
    private function isLegacyFlatDefinition(array $definition, array $draftAware, array $events): bool
    {
        return array_key_exists('created_event', $definition)
            || array_key_exists('updated_event', $definition)
            || array_key_exists('deleted_event', $definition)
            || array_key_exists('corrected_event', $definition)
            || (! array_key_exists('aggregate', $definition) && ! array_key_exists('projection', $definition))
            || (! array_key_exists('resource', $definition) && ! isset($events['corrected']))
            || (! array_key_exists('projection', $definition) && array_key_exists('projection', $draftAware));
    }

    /**
     * @param  array<string, mixed>  $value
     * @return array<string, mixed>
     */
    private function stripInternalKeys(array $value): array
    {
        $exportable = [];

        foreach ($value as $key => $entry) {
            if (is_string($key) && str_starts_with($key, '__')) {
                continue;
            }

            $exportable[$key] = is_array($entry)
                ? $this->stripInternalKeys($entry)
                : $entry;
        }

        return $exportable;
    }
}
