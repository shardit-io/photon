<?php

declare(strict_types=1);

namespace Init\Photon\Generated;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Init\Photon\CodeGeneration\Aggregates\GeneratedAggregateRegistryEditor;
use Init\Photon\Filament\EventSourcedResource;
use Init\Photon\VersionedState\Aggregate as VersionedAggregate;
use Init\Photon\VersionedState\AggregateRegistry;
use Init\Photon\VersionedState\Async\AsyncProjector;
use Init\Photon\VersionedState\Async\AsyncProjectorRegistry;
use Init\Photon\VersionedState\Async\AggregateStateReadBarrier;
use Init\Photon\VersionedState\Async\ReadBarrierRegistry;
use Init\Photon\VersionedState\Command;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\CorrectionEvent;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventTypeRegistry;
use Init\Photon\VersionedState\Projector;
use Init\Photon\VersionedState\ProjectorRegistry;
use Init\Photon\VersionedState\References\ProjectionModelRegistry;
use Init\Photon\VersionedState\ReleasePreviewDefinition;
use Init\Photon\VersionedState\Releases\DraftAwareProjectionRegistration;
use Init\Photon\VersionedState\Releases\DraftAwareProjectionRegistry;
use Init\Photon\VersionedState\Sagas\Saga;
use Init\Photon\VersionedState\Sagas\SagaRegistry;
use Init\Photon\VersionedState\Upcaster;
use Init\Photon\VersionedState\UpcasterRegistry;
use RuntimeException;

final class GeneratedAggregateRegistry
{
    private static ?string $cachedManifestSignature = null;

    /** @var array<string, array<string, mixed>>|null */
    private static ?array $cachedDefinitions = null;

    /** @var array<string, array<string, mixed>>|null */
    private static ?array $cachedValidatedDefinitions = null;

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function definitions(Application $app): array
    {
        self::refreshCaches($app);

        return self::$cachedDefinitions ?? [];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function validatedDefinitions(Application $app): array
    {
        self::refreshCaches($app);

        return self::$cachedValidatedDefinitions ?? [];
    }

    public static function flushDefinitionsCache(): void
    {
        self::$cachedManifestSignature = null;
        self::$cachedDefinitions = null;
        self::$cachedValidatedDefinitions = null;
    }

    public static function register(Application $app): void
    {
        $eventTypes = $app->make(EventTypeRegistry::class);
        $commandBus = $app->make(CommandBus::class);
        $projectors = $app->make(ProjectorRegistry::class);
        $aggregates = $app->make(AggregateRegistry::class);
        $projectionModels = $app->make(ProjectionModelRegistry::class);
        $readBarriers = $app->make(ReadBarrierRegistry::class);
        $asyncProjectors = $app->make(AsyncProjectorRegistry::class);
        $draftAware = $app->make(DraftAwareProjectionRegistry::class);
        $upcasters = $app->make(UpcasterRegistry::class);
        $sagas = $app->make(SagaRegistry::class);

        foreach (self::validatedDefinitions($app) as $definition) {
            /** @var array{created: string, updated: string, deleted: string, corrected: string} $events */
            $events = $definition['events'];
            /** @var string $aggregateType */
            $aggregateType = $definition['aggregate_type'];
            /** @var string $command */
            $command = $definition['command'];
            /** @var string $handler */
            $handler = $definition['handler'];
            /** @var string $projector */
            $projector = $definition['projector'];
            /** @var string $projection */
            $projection = $definition['projection'];
            /** @var string $aggregate */
            $aggregate = $definition['aggregate'];

            foreach (['created', 'updated', 'deleted'] as $key) {
                $eventTypes->register($events[$key]);
            }

            if (($definition['__register_corrected_event'] ?? false) === true) {
                $eventTypes->register($events['corrected']);
            }

            if (($definition['__register_aggregate'] ?? false) === true) {
                $aggregates->register($aggregateType, $aggregate);
            }

            $projectionModels->register($aggregateType, $projection);
            $commandBus->register($command, $handler);

            $projectorInstance = $app->make($projector);
            if ($projectorInstance instanceof Projector) {
                $projectors->register($projectorInstance);
            }

            if ($projectorInstance instanceof AsyncProjector) {
                try {
                    $asyncProjectors->register($projectorInstance);
                } catch (\LogicException) {
                    // Re-registering the same generated manifest during a single test
                    // boot should remain harmless.
                }
            }

            if (($definition['__register_resource'] ?? false) === true) {
                /** @var string $resource */
                $resource = $definition['resource'];

                try {
                    $readBarriers->register(new AggregateStateReadBarrier(
                        $app->make('db')->connection(),
                        $resource::readYourWritesSurface(),
                        $projection,
                        relevantProjectors: $projectorInstance instanceof AsyncProjector
                            ? [$projectorInstance::class]
                            : [],
                    ));
                } catch (\LogicException) {
                    // Re-registering the same generated manifest during a single test
                    // boot should remain harmless.
                }
            }

            foreach (($definition['upcasters'] ?? []) as $upcasterDefinition) {
                /** @var array{class: class-string<Upcaster>, event: class-string<Event>, from_version: int} $upcasterDefinition */
                if ($upcasters->hasHop($upcasterDefinition['event'], $upcasterDefinition['from_version'])) {
                    continue;
                }

                $upcasters->register(
                    $upcasterDefinition['event'],
                    $upcasterDefinition['from_version'],
                    $app->make($upcasterDefinition['class']),
                );
            }

            $sagaDefinition = $definition['saga'] ?? null;
            if (
                is_array($sagaDefinition)
                && is_string($sagaDefinition['workflow'] ?? null)
                && ! $sagas->hasWorkflowClass($sagaDefinition['workflow'])
            ) {
                $sagas->register(
                    $sagaDefinition['workflow'],
                    is_string($sagaDefinition['starts_on_event'] ?? null)
                        ? $sagaDefinition['starts_on_event']
                        : null,
                );
            }

            /** @var array<string, mixed> $draftAwareDefinition */
            $draftAwareDefinition = $definition['draft_aware'];
            /** @var string $table */
            $table = $draftAwareDefinition['table'];
            /** @var string $primaryKey */
            $primaryKey = $draftAwareDefinition['primary_key'];
            $draftFields = $draftAwareDefinition['draft_fields'] ?? null;
            $releasePreviewDriver = $draftAwareDefinition['release_preview_driver'] ?? null;
            $releasePublishDriver = $draftAwareDefinition['release_publish_driver'] ?? null;
            $mergeSurfaceProvider = $draftAwareDefinition['merge_surface_provider'] ?? null;
            $strictMode = (bool) ($draftAwareDefinition['draft_lock_on_release_conflict'] ?? false);

            $releasePreview = is_string($releasePreviewDriver) && $releasePreviewDriver !== ''
                ? new ReleasePreviewDefinition(
                    aggregateType: $aggregateType,
                    payloadColumn: 'release_payload',
                    aggregateVersionColumn: 'release_aggregate_version',
                    driverClass: $releasePreviewDriver,
                )
                : null;

            $draftAware->register(new DraftAwareProjectionRegistration(
                aggregateType: $aggregateType,
                projectionClass: $projection,
                table: $table,
                primaryKey: $primaryKey,
                draftFields: is_array($draftFields) ? $draftFields : [
                    'payload' => 'draft_payload',
                    'aggregate_version' => 'draft_aggregate_version',
                    'base_event_id' => 'draft_base_event_id',
                    'stale_since' => 'draft_stale_since',
                ],
                releasePreview: $releasePreview,
                releasePublishDriver: is_string($releasePublishDriver) ? $releasePublishDriver : null,
                mergeSurfaceProvider: is_string($mergeSurfaceProvider) ? $mergeSurfaceProvider : null,
                draftLockOnReleaseConflict: $strictMode,
            ));
        }
    }

    public static function classExists(string $class): bool
    {
        if (class_exists($class) || interface_exists($class)) {
            return true;
        }

        $prefix = 'Init\\Photon\\';

        if (! str_starts_with($class, $prefix)) {
            return false;
        }

        $relativeClass = substr($class, strlen($prefix));
        $path = dirname(__DIR__).'/'.str_replace('\\', '/', $relativeClass).'.php';

        if (! is_file($path)) {
            return false;
        }

        require_once $path;

        return class_exists($class, false) || interface_exists($class, false);
    }

    private static function refreshCaches(Application $app): void
    {
        $manifestPath = __DIR__.'/generated_aggregates.php';
        clearstatcache(true, $manifestPath);

        if (! is_file($manifestPath)) {
            self::$cachedManifestSignature = null;
            self::$cachedDefinitions = [];
            self::$cachedValidatedDefinitions = [];

            return;
        }

        $manifestSignature = self::manifestSignature($manifestPath);

        if (
            self::$cachedManifestSignature === $manifestSignature
            && self::$cachedDefinitions !== null
            && self::$cachedValidatedDefinitions !== null
        ) {
            return;
        }

        $definitions = $app->make(GeneratedAggregateRegistryEditor::class)->load($manifestPath);
        $validatedDefinitions = [];

        foreach ($definitions as $aggregate => $definition) {
            $validatedDefinition = self::validatedDefinition($app, $aggregate, $definition);

            if ($validatedDefinition === null) {
                continue;
            }

            $validatedDefinitions[$aggregate] = $validatedDefinition;
        }

        self::$cachedManifestSignature = $manifestSignature;
        self::$cachedDefinitions = $definitions;
        self::$cachedValidatedDefinitions = $validatedDefinitions;
    }

    private static function manifestSignature(string $manifestPath): string
    {
        $mtime = filemtime($manifestPath);
        $size = filesize($manifestPath);

        return sprintf('%s:%s', $mtime === false ? 'missing' : (string) $mtime, $size === false ? 'missing' : (string) $size);
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return array<string, mixed>|null
     */
    private static function validatedDefinition(Application $app, string $aggregate, array $definition): ?array
    {
        $events = $definition['events'] ?? null;
        $sourceShape = is_string($definition['__source_shape'] ?? null)
            ? $definition['__source_shape']
            : 'rich';

        if (
            ! is_array($events)
            || ! is_string($events['created'] ?? null)
            || ! is_string($events['updated'] ?? null)
            || ! is_string($events['deleted'] ?? null)
            || ! is_string($events['corrected'] ?? null)
            || ! is_string($definition['aggregate_type'] ?? null)
            || ! is_string($definition['aggregate'] ?? null)
            || ! is_string($definition['projection'] ?? null)
            || ! is_string($definition['resource'] ?? null)
            || ! is_string($definition['command'] ?? null)
            || ! is_string($definition['handler'] ?? null)
            || ! is_string($definition['projector'] ?? null)
            || ! is_array($definition['draft_aware'] ?? null)
        ) {
            if ($sourceShape !== 'legacy_flat') {
                self::reportInvalidRichDefinition($app, $aggregate, ['manifest_shape']);
            }

            return null;
        }

        return $sourceShape === 'legacy_flat'
            ? self::validateLegacyDefinition($definition)
            : self::validateRichDefinition($app, $aggregate, $definition);
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return array<string, mixed>|null
     */
    private static function validateRichDefinition(Application $app, string $aggregate, array $definition): ?array
    {
        $invalidComponents = [];

        foreach (self::requiredRichComponents($definition) as $component => $isValid) {
            if (! $isValid) {
                $invalidComponents[] = $component;
            }
        }

        $validatedUpcasters = [];
        foreach (($definition['upcasters'] ?? []) as $index => $upcasterDefinition) {
            $validatedUpcaster = self::validatedUpcasterDefinition($upcasterDefinition);

            if ($validatedUpcaster === null) {
                $invalidComponents[] = sprintf('upcasters[%d]', $index);

                continue;
            }

            $validatedUpcasters[] = $validatedUpcaster;
        }

        $validatedSaga = self::validatedSagaDefinition($definition['saga'] ?? null);
        if (($definition['saga'] ?? null) !== null && $validatedSaga === null) {
            $invalidComponents[] = 'saga.workflow';
        }

        if ($invalidComponents !== []) {
            self::reportInvalidRichDefinition($app, $aggregate, $invalidComponents);

            return null;
        }

        $validated = $definition;
        $validated['upcasters'] = $validatedUpcasters;
        $validated['__register_aggregate'] = true;
        $validated['__register_corrected_event'] = true;
        $validated['__register_resource'] = true;

        if ($validatedSaga === null) {
            unset($validated['saga']);
        } else {
            $validated['saga'] = $validatedSaga;
        }

        return $validated;
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return array<string, mixed>|null
     */
    private static function validateLegacyDefinition(array $definition): ?array
    {
        $events = $definition['events'] ?? null;

        if (
            ! is_array($events)
            || ! self::isEventClass($events['created'] ?? null)
            || ! self::isEventClass($events['updated'] ?? null)
            || ! self::isEventClass($events['deleted'] ?? null)
            || ! self::isProjectionClass($definition['projection'] ?? null)
            || ! self::isCommandClass($definition['command'] ?? null)
            || ! self::classExists((string) ($definition['handler'] ?? null))
            || ! self::isProjectorClass($definition['projector'] ?? null)
        ) {
            return null;
        }

        $validated = $definition;
        $validated['upcasters'] = array_values(array_filter(
            array_map(self::validatedUpcasterDefinition(...), $definition['upcasters'] ?? []),
        ));
        $validated['__register_aggregate'] = self::isAggregateClass($definition['aggregate'] ?? null);
        $validated['__register_corrected_event'] = self::isCorrectionEventClass($definition['events']['corrected'] ?? null);
        $validated['__register_resource'] = self::isUsableResourceClass($definition['resource'] ?? null);

        $validatedSaga = self::validatedSagaDefinition($definition['saga'] ?? null);
        if ($validatedSaga === null) {
            unset($validated['saga']);
        } else {
            $validated['saga'] = $validatedSaga;
        }

        return $validated;
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return array<string, bool>
     */
    private static function requiredRichComponents(array $definition): array
    {
        /** @var array<string, mixed> $events */
        $events = $definition['events'];

        return [
            'events.created' => self::isEventClass($events['created'] ?? null),
            'events.updated' => self::isEventClass($events['updated'] ?? null),
            'events.deleted' => self::isEventClass($events['deleted'] ?? null),
            'events.corrected' => self::isCorrectionEventClass($events['corrected'] ?? null),
            'aggregate' => self::isAggregateClass($definition['aggregate'] ?? null),
            'projection' => self::isProjectionClass($definition['projection'] ?? null),
            'resource' => self::isUsableResourceClass($definition['resource'] ?? null),
            'command' => self::isCommandClass($definition['command'] ?? null),
            'handler' => self::classExists((string) ($definition['handler'] ?? null)),
            'projector' => self::isProjectorClass($definition['projector'] ?? null),
        ];
    }

    /**
     * @param  mixed  $definition
     * @return array{class: class-string<Upcaster>, event: class-string<Event>, from_version: int}|null
     */
    private static function validatedUpcasterDefinition(mixed $definition): ?array
    {
        if (! is_array($definition)) {
            return null;
        }

        $class = $definition['class'] ?? null;
        $event = $definition['event'] ?? null;
        $fromVersion = $definition['from_version'] ?? null;

        if (
            ! is_string($class)
            || ! self::isUpcasterClass($class)
            || ! is_string($event)
            || ! self::isEventClass($event)
            || ! is_int($fromVersion)
        ) {
            return null;
        }

        return [
            'class' => $class,
            'event' => $event,
            'from_version' => $fromVersion,
        ];
    }

    /**
     * @param  mixed  $definition
     * @return array{workflow: class-string<Saga>, starts_on_event: class-string<Event>|string|null}|null
     */
    private static function validatedSagaDefinition(mixed $definition): ?array
    {
        if (! is_array($definition) || ! is_string($definition['workflow'] ?? null)) {
            return null;
        }

        $workflow = $definition['workflow'];
        if (! self::isSagaClass($workflow)) {
            return null;
        }

        return [
            'workflow' => $workflow,
            'starts_on_event' => is_string($definition['starts_on_event'] ?? null)
                ? $definition['starts_on_event']
                : null,
        ];
    }

    /**
     * @param  list<string>  $invalidComponents
     */
    private static function reportInvalidRichDefinition(Application $app, string $aggregate, array $invalidComponents): void
    {
        $message = sprintf(
            'Generated aggregate [%s] manifest entry is invalid: %s.',
            $aggregate,
            implode(', ', $invalidComponents),
        );

        logger()->warning($message, [
            'aggregate' => $aggregate,
            'invalid_components' => $invalidComponents,
        ]);

        if (! $app->environment(['local', 'testing'])) {
            throw new RuntimeException($message);
        }
    }

    private static function isEventClass(mixed $class): bool
    {
        return is_string($class)
            && self::classExists($class)
            && is_subclass_of($class, Event::class);
    }

    private static function isCorrectionEventClass(mixed $class): bool
    {
        return is_string($class)
            && self::classExists($class)
            && is_subclass_of($class, CorrectionEvent::class);
    }

    private static function isAggregateClass(mixed $class): bool
    {
        return is_string($class)
            && self::classExists($class)
            && is_subclass_of($class, VersionedAggregate::class);
    }

    private static function isProjectionClass(mixed $class): bool
    {
        return is_string($class)
            && self::classExists($class)
            && is_subclass_of($class, Model::class);
    }

    private static function isCommandClass(mixed $class): bool
    {
        return is_string($class)
            && self::classExists($class)
            && is_subclass_of($class, Command::class);
    }

    private static function isProjectorClass(mixed $class): bool
    {
        return is_string($class)
            && self::classExists($class)
            && is_subclass_of($class, Projector::class);
    }

    private static function isUpcasterClass(mixed $class): bool
    {
        return is_string($class)
            && self::classExists($class)
            && is_subclass_of($class, Upcaster::class);
    }

    private static function isSagaClass(mixed $class): bool
    {
        return is_string($class)
            && self::classExists($class)
            && is_subclass_of($class, Saga::class);
    }

    private static function isUsableResourceClass(mixed $class): bool
    {
        if (
            ! is_string($class)
            || ! self::classExists($class)
            || ! is_subclass_of($class, EventSourcedResource::class)
        ) {
            return false;
        }

        try {
            $pages = $class::eventSourcedPages();

            return trim((string) $pages->editPage) !== '';
        } catch (\Throwable) {
            return false;
        }
    }
}
