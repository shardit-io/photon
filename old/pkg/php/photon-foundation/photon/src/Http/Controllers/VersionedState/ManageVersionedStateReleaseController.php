<?php

declare(strict_types=1);

namespace Init\Photon\Http\Controllers\VersionedState;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\CausationContext;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\ConcurrencyException;
use Init\Photon\VersionedState\Releases\Commands\CancelRelease;
use Init\Photon\VersionedState\Releases\Commands\CreateRelease;
use Init\Photon\VersionedState\Releases\Commands\PublishRelease;
use Init\Photon\VersionedState\Releases\Commands\RemoveAggregateFromRelease;
use Init\Photon\VersionedState\Releases\Commands\ScheduleRelease;
use Init\Photon\VersionedState\Releases\Commands\UpdateReleaseDetails;
use Init\Photon\VersionedState\Releases\ReleaseView;
use Init\Photon\VersionedState\Studio\VersionedStateStudioPayloads;

final class ManageVersionedStateReleaseController extends Controller
{
    public function create(
        Request $request,
        CommandBus $commands,
        VersionedStateStudioPayloads $payloads,
    ): JsonResponse {
        $validated = $request->validate([
            'id' => ['nullable', 'uuid'],
            'name' => ['required', 'string', 'max:255'],
            'dependsOnReleaseIds' => ['nullable', 'array'],
            'dependsOnReleaseIds.*' => ['string'],
        ]);
        $releaseId = isset($validated['id']) && trim((string) $validated['id']) !== ''
            ? (string) $validated['id']
            : (string) Str::uuid7();

        return $this->dispatchReleaseCommand(
            fn () => $commands->dispatch(new CreateRelease(
                aggregateId: $releaseId,
                name: (string) $validated['name'],
                dependsOnReleaseIds: array_values($validated['dependsOnReleaseIds'] ?? []),
            )),
            $releaseId,
            $payloads,
        );
    }

    public function update(
        Request $request,
        string $release,
        CommandBus $commands,
        VersionedStateStudioPayloads $payloads,
    ): JsonResponse {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'expectedAggregateVersion' => ['nullable', 'integer', 'min:0'],
            'dependsOnReleaseIds' => ['nullable', 'array'],
            'dependsOnReleaseIds.*' => ['string'],
        ]);

        return $this->dispatchReleaseCommand(
            fn () => $commands->dispatch(new UpdateReleaseDetails(
                aggregateId: $release,
                expectedAggregateVersion: $this->expectedVersion($release, $validated),
                name: (string) $validated['name'],
                dependsOnReleaseIds: array_values($validated['dependsOnReleaseIds'] ?? []),
            )),
            $release,
            $payloads,
        );
    }

    public function schedule(
        Request $request,
        string $release,
        CommandBus $commands,
        VersionedStateStudioPayloads $payloads,
    ): JsonResponse {
        $validated = $request->validate([
            'scheduledFor' => ['required', 'string'],
            'expectedAggregateVersion' => ['nullable', 'integer', 'min:0'],
        ]);

        return $this->dispatchReleaseCommand(
            fn () => $commands->dispatch(new ScheduleRelease(
                aggregateId: $release,
                expectedAggregateVersion: $this->expectedVersion($release, $validated),
                scheduledFor: new DateTimeImmutable((string) $validated['scheduledFor'], new DateTimeZone('UTC')),
            )),
            $release,
            $payloads,
        );
    }

    public function publish(
        Request $request,
        string $release,
        CommandBus $commands,
        VersionedStateStudioPayloads $payloads,
    ): JsonResponse {
        $validated = $request->validate([
            'expectedAggregateVersion' => ['nullable', 'integer', 'min:0'],
        ]);

        return $this->dispatchReleaseCommand(
            fn () => $commands->dispatch(new PublishRelease(
                aggregateId: $release,
                expectedAggregateVersion: $this->expectedVersion($release, $validated),
            )),
            $release,
            $payloads,
        );
    }

    public function cancel(
        Request $request,
        string $release,
        CommandBus $commands,
        VersionedStateStudioPayloads $payloads,
    ): JsonResponse {
        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:1000'],
            'expectedAggregateVersion' => ['nullable', 'integer', 'min:0'],
        ]);

        return $this->dispatchReleaseCommand(
            fn () => $commands->dispatch(new CancelRelease(
                aggregateId: $release,
                expectedAggregateVersion: $this->expectedVersion($release, $validated),
                reason: isset($validated['reason']) ? (string) $validated['reason'] : null,
            )),
            $release,
            $payloads,
        );
    }

    /**
     * A2 remove-from-release — detach an aggregate from a draft/scheduled release.
     * Generic across aggregate types (the {aggregateType} segment is a registry slug
     * like "document"); the handler appends the removal tombstone.
     */
    public function removeContent(
        Request $request,
        string $release,
        string $aggregateType,
        string $aggregateId,
        CommandBus $commands,
        VersionedStateStudioPayloads $payloads,
    ): JsonResponse {
        return $this->dispatchReleaseCommand(
            fn () => $commands->dispatch(new RemoveAggregateFromRelease(
                releaseId: $release,
                targetAggregateType: $aggregateType,
                targetAggregateId: $aggregateId,
            )),
            $release,
            $payloads,
        );
    }

    /**
     * @param  \Closure(): mixed  $dispatch
     */
    private function dispatchReleaseCommand(
        \Closure $dispatch,
        string $releaseId,
        VersionedStateStudioPayloads $payloads,
    ): JsonResponse {
        try {
            $dispatch();
        } catch (ConcurrencyException $exception) {
            return response()->json([
                'ok' => false,
                'conflict' => [
                    'kind' => 'concurrency',
                    'message' => $exception->getMessage(),
                    'aggregateType' => $exception->aggregateType,
                    'aggregateId' => $exception->aggregateId,
                    'expectedAggregateVersion' => $exception->expectedVersion,
                    'actualAggregateVersion' => $exception->actualVersion,
                ],
            ], 409);
        }

        return response()->json($payloads->commandResult(
            [
                'aggregateType' => 'release',
                'aggregateId' => $releaseId,
            ],
            app(CausationContext::class)->lastRecordedEventId(),
        ));
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function expectedVersion(string $releaseId, array $input): int
    {
        if (isset($input['expectedAggregateVersion'])) {
            return (int) $input['expectedAggregateVersion'];
        }

        $release = ReleaseView::query()->find($releaseId);

        return $release instanceof ReleaseView ? $release->getVersionAttribute() : 0;
    }
}
