<?php

declare(strict_types=1);

namespace Init\Photon\Filament\Actions;

use Illuminate\Support\Str;
use Init\Photon\Filament\Support\ActorFromAuth;
use Init\Photon\VersionedState\CausationContext;
use Init\Photon\VersionedState\Command;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\Temporal\WorkflowContext;

final class DispatchCommand
{
    /**
     * Wrap the command dispatch in a WorkflowContext scope to ensure correlation,
     * causation, and actor information are preserved.
     */
    public static function run(Command $command, ?WorkflowContext $context = null): mixed
    {
        $ctx = $context ?? self::makeContext();

        return WorkflowContext::scope($ctx, function () use ($command) {
            /** @var CommandBus $bus */
            $bus = app(CommandBus::class);

            return $bus->dispatch($command);
        });
    }

    public static function makeContext(): WorkflowContext
    {
        $ambient = WorkflowContext::current();

        return new WorkflowContext(
            correlationId: $ambient?->correlationId ?? (string) Str::uuid7(),
            commandId: (string) Str::uuid7(),
            actor: $ambient?->actor ?? ActorFromAuth::resolve(),
            operationId: $ambient?->operationId,
        );
    }

    public static function lastRecordedEventId(): ?string
    {
        /** @var CausationContext $causation */
        $causation = app(CausationContext::class);

        return $causation->lastRecordedEventId();
    }
}
