<?php

declare(strict_types=1);

namespace Init\Photon\CodeGeneration\Aggregates;

use Illuminate\Support\Str;
use RuntimeException;

final class AggregateGenerator
{
    public function __construct(
        private readonly string $packageRoot,
        private readonly GeneratedAggregateRegistryEditor $registryEditor,
    ) {}

    public function plan(string $name, AggregateGenerationOptions $options): GeneratedAggregatePlan
    {
        $aggregate = trim($name);

        if (! preg_match('/^[A-Z][A-Za-z0-9]*$/', $aggregate)) {
            throw new RuntimeException('Aggregate name must be StudlyCase and contain only letters and numbers.');
        }

        $aggregateType = Str::snake($aggregate);
        $table = Str::plural($aggregateType);
        $pluralAggregate = Str::pluralStudly($aggregate);
        $timestamp = gmdate('Y_m_d_His');
        $baseNamespace = 'Init\\Photon\\Generated\\'.$aggregate;
        $generatedRoot = $this->packageRoot.'/src/Generated/'.$aggregate;
        $migrationPath = $this->packageRoot.'/database/migrations/'.$timestamp.'_create_'.$table.'_table.php';
        $registryPath = $this->packageRoot.'/src/Generated/generated_aggregates.php';
        $featureTestRoot = $this->packageRoot.'/tests/Feature/VersionedState/Generated/'.$aggregate;
        $upcasterTestRoot = $this->packageRoot.'/tests/VersionedState/Generated/'.$aggregate;

        $context = [
            'aggregate' => $aggregate,
            'aggregateType' => $aggregateType,
            'table' => $table,
            'baseNamespace' => $baseNamespace,
            'pluralAggregate' => $pluralAggregate,
            'createdSchemaVersion' => $options->withUpcaster ? '2' : '1',
        ];

        $writes = [
            $generatedRoot.'/'.$aggregate.'Aggregate.php' => $this->renderStub('Aggregate.php.stub', $context),
            $generatedRoot.'/'.$aggregate.'Projection.php' => $this->renderStub('Projection.php.stub', $context),
            $generatedRoot.'/Events/'.$aggregate.'Created.php' => $this->renderStub('EventCreated.php.stub', $context),
            $generatedRoot.'/Events/'.$aggregate.'Updated.php' => $this->renderStub('EventUpdated.php.stub', $context),
            $generatedRoot.'/Events/'.$aggregate.'Deleted.php' => $this->renderStub('EventDeleted.php.stub', $context),
            $generatedRoot.'/Events/'.$aggregate.'Corrected.php' => $this->renderStub('EventCorrected.php.stub', $context),
            $generatedRoot.'/'.$aggregate.'Command.php' => $this->renderStub('Command.php.stub', $context),
            $generatedRoot.'/'.$aggregate.'CommandHandler.php' => $this->renderStub('CommandHandler.php.stub', $context),
            $generatedRoot.'/'.$aggregate.'Projector.php' => $this->renderStub('Projector.php.stub', $context),
            $generatedRoot.'/Filament/'.$aggregate.'Resource.php' => $this->renderStub('Resource.php.stub', $context),
            $generatedRoot.'/Filament/Pages/List'.$pluralAggregate.'.php' => $this->renderStub('ListPage.php.stub', $context),
            $generatedRoot.'/Filament/Pages/Create'.$aggregate.'.php' => $this->renderStub('CreatePage.php.stub', $context),
            $generatedRoot.'/Filament/Pages/Edit'.$aggregate.'.php' => $this->renderStub('EditPage.php.stub', $context),
            $migrationPath => $this->renderStub('Migration.php.stub', $context),
        ];

        if ($options->withTests) {
            $writes[$featureTestRoot.'/'.$aggregate.'AggregateTest.php'] = $this->renderStub('TestAggregate.php.stub', $context);
            $writes[$featureTestRoot.'/'.$aggregate.'ProjectionTest.php'] = $this->renderStub('TestProjection.php.stub', $context);
            $writes[$featureTestRoot.'/'.$aggregate.'CorrectionTest.php'] = $this->renderStub('TestCorrection.php.stub', $context);
        }

        if ($options->withUpcaster) {
            $writes[$generatedRoot.'/Upcasters/'.$aggregate.'CreatedV1ToV2Upcaster.php'] = $this->renderStub('Upcaster.php.stub', $context);

            if ($options->withTests) {
                $writes[$upcasterTestRoot.'/'.$aggregate.'UpcasterTest.php'] = $this->renderStub('TestUpcaster.php.stub', $context);
            }
        }

        if ($options->withSaga) {
            $writes[$generatedRoot.'/Sagas/'.$aggregate.'Saga.php'] = $this->renderStub('Saga.php.stub', $context);
        }

        $definitions = $this->registryEditor->upsert(
            $this->registryEditor->load($registryPath),
            $aggregate,
            $this->registryDefinition($aggregate, $aggregateType, $table, $options),
        );
        $registryContents = $this->registryEditor->export($definitions);

        $collisions = [];

        foreach (array_keys($writes) as $path) {
            if (is_file($path)) {
                $collisions[] = $path;
            }
        }

        return new GeneratedAggregatePlan(
            aggregate: $aggregate,
            aggregateType: $aggregateType,
            table: $table,
            writes: $writes,
            registryPath: $registryPath,
            registryContents: $registryContents,
            collisions: $collisions,
        );
    }

    public function generate(string $name, AggregateGenerationOptions $options): GeneratedAggregatePlan
    {
        return $this->write($this->plan($name, $options));
    }

    public function write(GeneratedAggregatePlan $plan): GeneratedAggregatePlan
    {
        if ($plan->collisions !== []) {
            throw new RuntimeException('Generation blocked by file collisions.');
        }

        $written = [];
        $originalRegistry = is_file($plan->registryPath)
            ? (string) file_get_contents($plan->registryPath)
            : null;

        try {
            foreach ($plan->writes as $path => $contents) {
                $directory = dirname($path);

                if (! is_dir($directory) && ! mkdir($directory, 0777, true) && ! is_dir($directory)) {
                    throw new RuntimeException(sprintf('Unable to create directory [%s].', $directory));
                }

                if (file_put_contents($path, $contents) === false) {
                    throw new RuntimeException(sprintf('Unable to write [%s].', $path));
                }

                $written[] = $path;
            }

            $registryDirectory = dirname($plan->registryPath);

            if (! is_dir($registryDirectory) && ! mkdir($registryDirectory, 0777, true) && ! is_dir($registryDirectory)) {
                throw new RuntimeException(sprintf('Unable to create directory [%s].', $registryDirectory));
            }

            if (file_put_contents($plan->registryPath, $plan->registryContents) === false) {
                throw new RuntimeException(sprintf('Unable to write [%s].', $plan->registryPath));
            }

            return $plan;
        } catch (\Throwable $e) {
            foreach (array_reverse($written) as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }

            if ($originalRegistry === null) {
                if (is_file($plan->registryPath)) {
                    unlink($plan->registryPath);
                }
            } elseif (file_put_contents($plan->registryPath, $originalRegistry) === false) {
                throw new RuntimeException('Failed to roll back generated aggregate registry.', previous: $e);
            }

            throw $e;
        }
    }

    private function renderStub(string $stub, array $context): string
    {
        $stubPath = $this->packageRoot.'/resources/stubs/photon-make-aggregate/'.$stub;

        if (! is_file($stubPath)) {
            throw new RuntimeException(sprintf('Missing stub [%s].', $stubPath));
        }

        $contents = (string) file_get_contents($stubPath);

        return strtr($contents, [
            '{{ aggregate }}' => $context['aggregate'],
            '{{ aggregate_type }}' => $context['aggregateType'],
            '{{ table }}' => $context['table'],
            '{{ base_namespace }}' => $context['baseNamespace'],
            '{{ plural_aggregate }}' => $context['pluralAggregate'],
            '{{ created_schema_version }}' => $context['createdSchemaVersion'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function registryDefinition(
        string $aggregate,
        string $aggregateType,
        string $table,
        AggregateGenerationOptions $options,
    ): array {
        $definition = [
            'aggregate_type' => $aggregateType,
            'aggregate' => 'Init\\Photon\\Generated\\'.$aggregate.'\\'.$aggregate.'Aggregate',
            'projection' => 'Init\\Photon\\Generated\\'.$aggregate.'\\'.$aggregate.'Projection',
            'resource' => 'Init\\Photon\\Generated\\'.$aggregate.'\\Filament\\'.$aggregate.'Resource',
            'events' => [
                'created' => 'Init\\Photon\\Generated\\'.$aggregate.'\\Events\\'.$aggregate.'Created',
                'updated' => 'Init\\Photon\\Generated\\'.$aggregate.'\\Events\\'.$aggregate.'Updated',
                'deleted' => 'Init\\Photon\\Generated\\'.$aggregate.'\\Events\\'.$aggregate.'Deleted',
                'corrected' => 'Init\\Photon\\Generated\\'.$aggregate.'\\Events\\'.$aggregate.'Corrected',
            ],
            'command' => 'Init\\Photon\\Generated\\'.$aggregate.'\\'.$aggregate.'Command',
            'handler' => 'Init\\Photon\\Generated\\'.$aggregate.'\\'.$aggregate.'CommandHandler',
            'projector' => 'Init\\Photon\\Generated\\'.$aggregate.'\\'.$aggregate.'Projector',
            'draft_aware' => [
                'table' => $table,
                'primary_key' => 'id',
                'draft_fields' => [
                    'payload' => 'draft_payload',
                    'aggregate_version' => 'draft_aggregate_version',
                    'base_event_id' => 'draft_base_event_id',
                    'stale_since' => 'draft_stale_since',
                ],
            ],
        ];

        if ($options->withUpcaster) {
            $definition['upcasters'] = [[
                'class' => 'Init\\Photon\\Generated\\'.$aggregate.'\\Upcasters\\'.$aggregate.'CreatedV1ToV2Upcaster',
                'event' => 'Init\\Photon\\Generated\\'.$aggregate.'\\Events\\'.$aggregate.'Created',
                'from_version' => 1,
            ]];
        }

        if ($options->withSaga) {
            $definition['saga'] = [
                'workflow' => 'Init\\Photon\\Generated\\'.$aggregate.'\\Sagas\\'.$aggregate.'Saga',
                'starts_on_event' => null,
            ];
        }

        return $definition;
    }
}
