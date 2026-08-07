<?php

declare(strict_types=1);

namespace Init\Settings\Support;

use Illuminate\Support\Str;
use Init\Photon\Authorization\CurrentActorResolver;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\Temporal\WorkflowContext;
use Init\Settings\Aggregates\Settings;
use Init\Settings\Commands\SaveSettings;

final class SettingsMutationService
{
    public function __construct(
        private readonly SettingsProjectionSource $source,
        private readonly CommandBus $commands,
        private readonly CurrentActorResolver $actors,
    ) {}

    /**
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    public function saveDefault(array $settings): array
    {
        $current = $this->source->resolvePayload();
        $payload = SettingsPayload::merge($current, $settings);
        $view = $this->source->view();

        $command = new SaveSettings(
            aggregateId: Settings::DEFAULT_ID,
            payload: $payload,
            expectedAggregateVersion: $view?->current_aggregate_version ?? 0,
        );

        $context = WorkflowContext::current() ?? new WorkflowContext(
            correlationId: (string) Str::uuid7(),
            commandId: (string) Str::uuid7(),
            actor: $this->actors->resolve(),
        );

        WorkflowContext::scope($context, fn () => $this->commands->dispatch($command));

        return $payload;
    }

    public function saveDefaultSection(string $key, mixed $value): void
    {
        $this->saveDefault([$key => $value]);
    }
}
