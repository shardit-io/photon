<?php

declare(strict_types=1);

namespace Init\Publication\Http\Studio;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Init\Photon\VersionedState\CausationContext;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\ConcurrencyException;
use Init\Photon\VersionedState\Releases\StaleDraftDetector;
use Init\Photon\VersionedState\Releases\StaleDraftMergeRequiredException;
use Init\Photon\VersionedState\Studio\VersionedStateStudioPayloads;
use Init\Publication\Aggregates\Publication as PublicationAggregate;
use Init\Publication\Commands\DiscardPublicationDraft;
use Init\Publication\Commands\PublishPublication;
use Init\Publication\Commands\ResolvePublicationDraftConflict;
use Init\Publication\Commands\RestoreFromRevision;
use Init\Publication\Commands\SavePublicationDraft;
use Init\Publication\Filament\Support\PublicationFilamentAccess;
use Init\Publication\Models\Publication;
use Init\Publication\Support\PublicationEventQuery;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class PublicationStudioController extends Controller
{
    public function state(
        Request $request,
        string $publication,
        PublicationEventQuery $events,
        PublicationFilamentAccess $access,
    ): JsonResponse {
        $record = $this->publication($publication);
        $this->authorize($record, $access);

        $validated = $request->validate([
            'surface' => ['nullable', 'in:draft,published,current,release'],
            'release_id' => ['nullable', 'string'],
        ]);
        $surface = (string) ($validated['surface'] ?? 'draft');
        $releaseId = isset($validated['release_id']) ? (string) $validated['release_id'] : null;

        return response()->json([
            'publication' => $this->recordPayload($record, $events, $surface),
            'editorState' => $events->editorState($record, $surface, $releaseId),
        ]);
    }

    public function saveDraft(
        Request $request,
        string $publication,
        CommandBus $commands,
        PublicationEventQuery $events,
        PublicationFilamentAccess $access,
        VersionedStateStudioPayloads $payloads,
    ): JsonResponse {
        $record = $this->publication($publication);
        $this->authorize($record, $access);
        $validated = $request->validate([
            'payload' => ['required', 'array'],
            'slug' => ['nullable', 'string', 'max:255'],
            'release_id' => ['nullable', 'string'],
            'expected_aggregate_version' => ['nullable', 'integer', 'min:0'],
        ]);

        return $this->dispatch(
            fn () => $commands->dispatch(new SavePublicationDraft(
                aggregateId: $publication,
                payload: $validated['payload'],
                expectedAggregateVersion: $this->expectedVersion($record, $events, $validated),
                slug: isset($validated['slug']) ? (string) $validated['slug'] : null,
                releaseId: isset($validated['release_id']) ? (string) $validated['release_id'] : null,
            )),
            $publication,
            $payloads,
        );
    }

    public function publish(
        Request $request,
        string $publication,
        CommandBus $commands,
        PublicationEventQuery $events,
        PublicationFilamentAccess $access,
        VersionedStateStudioPayloads $payloads,
    ): JsonResponse {
        $record = $this->publication($publication);
        $this->authorize($record, $access);
        $validated = $request->validate([
            'expected_aggregate_version' => ['nullable', 'integer', 'min:0'],
        ]);

        return $this->dispatch(
            fn () => $commands->dispatch(new PublishPublication(
                aggregateId: $publication,
                expectedAggregateVersion: $this->expectedVersion($record, $events, $validated),
            )),
            $publication,
            $payloads,
        );
    }

    public function discardDraft(
        Request $request,
        string $publication,
        CommandBus $commands,
        PublicationEventQuery $events,
        PublicationFilamentAccess $access,
        VersionedStateStudioPayloads $payloads,
    ): JsonResponse {
        $record = $this->publication($publication);
        $this->authorize($record, $access);
        $validated = $request->validate([
            'expected_aggregate_version' => ['nullable', 'integer', 'min:0'],
        ]);

        return $this->dispatch(
            fn () => $commands->dispatch(new DiscardPublicationDraft(
                aggregateId: $publication,
                expectedAggregateVersion: $this->expectedVersion($record, $events, $validated),
            )),
            $publication,
            $payloads,
        );
    }

    public function revisions(
        Request $request,
        string $publication,
        PublicationEventQuery $events,
        PublicationFilamentAccess $access,
    ): JsonResponse {
        $record = $this->publication($publication);
        $this->authorize($record, $access);
        $validated = $request->validate([
            'limit' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        return response()->json([
            'revisions' => $events->historyRows($publication, (int) ($validated['limit'] ?? PublicationEventQuery::DEFAULT_HISTORY_ROWS)),
        ]);
    }

    public function restoreRevision(
        Request $request,
        string $publication,
        string $event,
        CommandBus $commands,
        PublicationEventQuery $events,
        PublicationFilamentAccess $access,
        VersionedStateStudioPayloads $payloads,
    ): JsonResponse {
        $record = $this->publication($publication);
        $this->authorize($record, $access);
        abort_if($events->restorableRevision($publication, $event) === null, 422, 'This publication revision cannot be restored.');
        $validated = $request->validate([
            'expected_aggregate_version' => ['nullable', 'integer', 'min:0'],
        ]);

        return $this->dispatch(
            fn () => $commands->dispatch(new RestoreFromRevision(
                aggregateId: $publication,
                revisionEventId: $event,
                expectedAggregateVersion: $this->expectedVersion($record, $events, $validated),
            )),
            $publication,
            $payloads,
        );
    }

    public function conflict(
        Request $request,
        string $publication,
        PublicationFilamentAccess $access,
        StaleDraftDetector $drafts,
        VersionedStateStudioPayloads $payloads,
    ): JsonResponse {
        $record = $this->publication($publication);
        $this->authorize($record, $access);
        $validated = $request->validate([
            'release_id' => ['nullable', 'string'],
        ]);
        $resolution = $drafts->resolve(
            PublicationAggregate::TYPE,
            $publication,
            isset($validated['release_id']) ? (string) $validated['release_id'] : null,
        );

        return response()->json([
            'staleDraft' => $payloads->staleDraft($resolution),
        ]);
    }

    public function resolveConflict(
        Request $request,
        string $publication,
        CommandBus $commands,
        PublicationEventQuery $events,
        PublicationFilamentAccess $access,
        VersionedStateStudioPayloads $payloads,
    ): JsonResponse {
        $record = $this->publication($publication);
        $this->authorize($record, $access);
        $validated = $request->validate([
            'field_selections' => ['required', 'array'],
            'field_selections.*' => ['required', 'in:draft,current'],
            'expected_aggregate_version' => ['nullable', 'integer', 'min:0'],
        ]);

        return $this->dispatch(
            fn () => $commands->dispatch(new ResolvePublicationDraftConflict(
                aggregateId: $publication,
                fieldSelections: $validated['field_selections'],
                expectedAggregateVersion: $this->expectedVersion($record, $events, $validated),
            )),
            $publication,
            $payloads,
        );
    }

    private function publication(string $publication): Publication
    {
        $record = Publication::query()
            ->withReleasePlaceholders()
            ->find($publication);

        if (! $record instanceof Publication) {
            throw new NotFoundHttpException('Publication was not found.');
        }

        return $record;
    }

    private function authorize(Publication $publication, PublicationFilamentAccess $access): void
    {
        abort_unless($access->canManageRecord($publication), 403, 'You are not allowed to manage this publication.');
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function expectedVersion(Publication $record, PublicationEventQuery $events, array $input): int
    {
        if (isset($input['expected_aggregate_version'])) {
            return (int) $input['expected_aggregate_version'];
        }

        $surface = isset($input['release_id']) ? 'release' : 'draft';
        $editorState = $events->editorState(
            $record,
            $surface,
            isset($input['release_id']) ? (string) $input['release_id'] : null,
        );

        return (int) ($editorState['expected_aggregate_version'] ?? $events->latestAggregateVersion((string) $record->getKey()));
    }

    /**
     * @return array<string, mixed>
     */
    private function recordPayload(Publication $record, PublicationEventQuery $events, string $surface): array
    {
        $status = $record->getAttribute('status');
        $publishedAt = $record->getAttribute('published_at');

        return [
            'id' => (string) $record->getKey(),
            'entityCode' => (string) $record->getAttribute('entity_code'),
            'slug' => (string) $record->getAttribute('slug'),
            'status' => $status instanceof \BackedEnum
                ? (string) $status->value
                : (is_string($status) ? $status : null),
            'publishedAt' => $publishedAt instanceof \DateTimeInterface ? $publishedAt->format(\DateTimeInterface::ATOM) : null,
            'payload' => $events->payloadFromRecord($record, $surface),
        ];
    }

    /**
     * @param  \Closure(): mixed  $dispatch
     */
    private function dispatch(
        \Closure $dispatch,
        string $publication,
        VersionedStateStudioPayloads $payloads,
    ): JsonResponse {
        try {
            $dispatch();
        } catch (StaleDraftMergeRequiredException $exception) {
            return response()->json([
                'ok' => false,
                'staleDraft' => $payloads->staleDraft($exception->resolution),
            ], 409);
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
                'aggregateType' => PublicationAggregate::TYPE,
                'aggregateId' => $publication,
            ],
            app(CausationContext::class)->lastRecordedEventId(),
        ));
    }
}
