<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Init\Photon\Contracts\PhotonMutationAccess;
use Init\Photon\Pages\Aggregates\Document;
use Init\Photon\Pages\Events\DocumentCreated;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Operations\Reversibility;

uses(RefreshDatabase::class);

function allowStudioReleaseAccess(): void
{
    app()->instance(PhotonMutationAccess::class, new class implements PhotonMutationAccess
    {
        public function authorize(string $documentKey): string
        {
            expect($documentKey)->toBe('releases');

            return 'Studio Test';
        }
    });
}

function insertStudioEvent(array $overrides = []): string
{
    $eventId = $overrides['event_id'] ?? '00000000-0000-7000-8000-000000000001';
    $appendOrder = (int) ($overrides['append_order'] ?? 1);
    $aggregateType = (string) ($overrides['aggregate_type'] ?? Document::TYPE);
    $aggregateId = (string) ($overrides['aggregate_id'] ?? '00000000-0000-7000-8000-000000000101');
    $aggregateVersion = (int) ($overrides['aggregate_version'] ?? 1);
    $bumps = (bool) ($overrides['bumps_aggregate_version'] ?? true);

    DB::table(EventStore::TABLE)->insert([
        'event_id' => $eventId,
        'append_order' => $appendOrder,
        'aggregate_type' => $aggregateType,
        'aggregate_id' => $aggregateId,
        'aggregate_version' => $aggregateVersion,
        'event_type' => $overrides['event_type'] ?? DocumentCreated::class,
        'schema_version' => $overrides['schema_version'] ?? 1,
        'payload' => json_encode($overrides['payload'] ?? [
            'documentId' => $aggregateId,
            'pageKey' => 'home',
            'documentPayload' => ['id' => 'home', 'name' => 'Home', 'route' => '/', 'blocks' => []],
        ], JSON_THROW_ON_ERROR),
        'metadata' => json_encode($overrides['metadata'] ?? ['actor' => 'Editor'], JSON_THROW_ON_ERROR),
        'parent_event_id' => $overrides['parent_event_id'] ?? null,
        'release_id' => $overrides['release_id'] ?? null,
        'operation_id' => $overrides['operation_id'] ?? null,
        'correlation_id' => $overrides['correlation_id'] ?? null,
        'effective_at' => $overrides['effective_at'] ?? '2026-06-01 10:00:00.000000',
        'recorded_at' => $overrides['recorded_at'] ?? '2026-06-01 10:00:00.000000',
        'bumps_aggregate_version' => $bumps,
    ]);

    DB::table('photon_event_write_guards')->insert([
        'event_id' => $eventId,
        'append_order' => $appendOrder,
        'bumps_aggregate_version' => $bumps,
        'guard_aggregate_type' => $bumps ? $aggregateType : null,
        'guard_aggregate_id' => $bumps ? $aggregateId : null,
        'guard_aggregate_version' => $bumps ? $aggregateVersion : null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $eventId;
}

it('returns document history with append-order pagination', function (): void {
    $documentId = '00000000-0000-7000-8000-000000000101';
    insertStudioEvent([
        'event_id' => '00000000-0000-7000-8000-000000000011',
        'append_order' => 11,
        'aggregate_id' => $documentId,
        'aggregate_version' => 1,
    ]);
    insertStudioEvent([
        'event_id' => '00000000-0000-7000-8000-000000000012',
        'append_order' => 12,
        'aggregate_id' => $documentId,
        'aggregate_version' => 2,
        'event_type' => 'Init\\Photon\\Pages\\Events\\DocumentMetadataUpdated',
        'payload' => [
            'documentId' => $documentId,
            'documentPayload' => ['id' => 'home', 'name' => 'Updated', 'route' => '/', 'blocks' => []],
        ],
    ]);

    $response = $this->getJson('/api/photon/v1/versioned-state/history?aggregateType=document&aggregateId='.$documentId.'&limit=1');

    $response->assertOk()
        ->assertJsonPath('entries.0.id', '00000000-0000-7000-8000-000000000012')
        ->assertJsonPath('nextCursor', '12');
});

it('returns revision preview base state with the current aggregate state', function (): void {
    $documentId = '00000000-0000-7000-8000-000000000101';
    $revisionId = insertStudioEvent([
        'event_id' => '00000000-0000-7000-8000-000000000041',
        'append_order' => 41,
        'aggregate_id' => $documentId,
        'aggregate_version' => 1,
        'payload' => [
            'documentId' => $documentId,
            'pageKey' => 'home',
            'documentPayload' => ['id' => 'home', 'name' => 'Revision name', 'route' => '/', 'blocks' => []],
        ],
        'effective_at' => '2026-06-01 10:00:00.000000',
        'recorded_at' => '2026-06-01 10:00:00.000000',
    ]);
    insertStudioEvent([
        'event_id' => '00000000-0000-7000-8000-000000000042',
        'append_order' => 42,
        'aggregate_id' => $documentId,
        'aggregate_version' => 2,
        'event_type' => 'Init\\Photon\\Pages\\Events\\DocumentMetadataUpdated',
        'payload' => [
            'documentId' => $documentId,
            'documentPayload' => ['id' => 'home', 'name' => 'Current name', 'route' => '/', 'blocks' => []],
        ],
        'effective_at' => '2026-06-01 11:00:00.000000',
        'recorded_at' => '2026-06-01 11:00:00.000000',
    ]);

    $this->getJson('/api/photon/v1/versioned-state/preview?aggregateType=document&aggregateId='.$documentId.'&lens=revision&revisionId='.$revisionId)
        ->assertOk()
        ->assertJsonPath('state.document_payload.name', 'Revision name')
        ->assertJsonPath('baseState.document_payload.name', 'Revision name')
        ->assertJsonPath('currentState.document_payload.name', 'Current name')
        ->assertJsonPath('historyEntry.id', $revisionId);
});

it('returns release contents and release preview without exposing a Next proxy', function (): void {
    allowStudioReleaseAccess();

    $releaseId = '00000000-0000-7000-8000-000000000201';
    $documentId = '00000000-0000-7000-8000-000000000101';

    DB::table('releases')->insert([
        'id' => $releaseId,
        'name' => 'June release',
        'status' => 'draft',
        'aggregate_version' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('release_contents')->insert([
        'release_id' => $releaseId,
        'aggregate_type' => Document::TYPE,
        'aggregate_id' => $documentId,
        'summary' => json_encode(['title' => 'Home'], JSON_THROW_ON_ERROR),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->getJson('/api/photon/v1/versioned-state/releases?aggregateType=document&aggregateId='.$documentId)
        ->assertOk()
        ->assertJsonPath('releases.0.id', $releaseId);

    $this->getJson('/api/photon/v1/versioned-state/preview?aggregateType=document&aggregateId='.$documentId.'&lens=release&releaseId='.$releaseId)
        ->assertOk()
        ->assertJsonPath('readonly', true)
        ->assertJsonPath('state.content.releaseId', $releaseId);
});

it('resolves document history by page key without treating it as a uuid document id', function (): void {
    $documentId = '00000000-0000-7000-8000-000000000101';
    insertStudioEvent([
        'event_id' => '00000000-0000-7000-8000-000000000021',
        'append_order' => 21,
        'aggregate_id' => $documentId,
    ]);

    DB::table('photon_document_views')->insert([
        'id' => $documentId,
        'page_key' => 'photon-home',
        'route' => '/',
        'name' => 'Home',
        'document_payload' => json_encode(['id' => 'photon-home', 'name' => 'Home', 'route' => '/', 'blocks' => []], JSON_THROW_ON_ERROR),
        'body_ref_id' => null,
        'body_aggregate_id' => null,
        'aggregate_version' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->getJson('/api/photon/v1/versioned-state/history?documentKey=photon-home&limit=1')
        ->assertOk()
        ->assertJsonPath('entries.0.id', '00000000-0000-7000-8000-000000000021');

    $this->getJson('/api/photon/v1/versioned-state/history?aggregateType=document&aggregateId=photon-home&pageKey=photon-home&limit=1')
        ->assertOk()
        ->assertJsonPath('entries.0.id', '00000000-0000-7000-8000-000000000021');

    $this->getJson('/api/photon/v1/versioned-state/history?aggregateType=document&aggregateId=package-static-only&limit=1')
        ->assertStatus(422)
        ->assertSee('Photon document history requires an event-sourced document aggregate id');
});

it('restores Photon document metadata by appending a new document event', function (): void {
    $documentId = '00000000-0000-7000-8000-000000000101';
    $eventId = insertStudioEvent([
        'event_id' => '00000000-0000-7000-8000-000000000031',
        'append_order' => 31,
        'aggregate_id' => $documentId,
        'aggregate_version' => 1,
        'payload' => [
            'documentId' => $documentId,
            'pageKey' => 'home',
            'documentPayload' => ['id' => 'home', 'name' => 'Restored', 'route' => '/', 'blocks' => []],
        ],
    ]);

    DB::table('photon_document_views')->insert([
        'id' => $documentId,
        'page_key' => 'home',
        'route' => '/',
        'name' => 'Current',
        'document_payload' => json_encode(['id' => 'home', 'name' => 'Current', 'route' => '/', 'blocks' => []], JSON_THROW_ON_ERROR),
        'body_ref_id' => null,
        'body_aggregate_id' => null,
        'aggregate_version' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->postJson('/api/photon/v1/versioned-state/restore', [
        'aggregateType' => Document::TYPE,
        'aggregateId' => $documentId,
        'revisionId' => $eventId,
        'expectedAggregateVersion' => 1,
    ])
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('aggregateVersion', 2);
});

it('returns typed operation rows, stale draft nulls, and unsupported command responses', function (): void {
    DB::table('operations')->insert([
        'id' => '00000000-0000-7000-8000-000000000401',
        'kind' => 'bulk.import',
        'status' => 'running',
        'started_at' => '2026-06-01 10:00:00.000000',
        'completed_at' => null,
        'parameters' => json_encode(['label' => 'Import'], JSON_THROW_ON_ERROR),
        'progress' => json_encode(['done' => 1], JSON_THROW_ON_ERROR),
        'progress_detail' => json_encode(['total' => 2], JSON_THROW_ON_ERROR),
        'parent_operation_id' => null,
        'reversibility' => Reversibility::StateOnly->value,
        'actor' => 'Editor',
    ]);

    $this->getJson('/api/photon/v1/versioned-state/operations')
        ->assertOk()
        ->assertJsonPath('operations.0.id', '00000000-0000-7000-8000-000000000401')
        ->assertJsonPath('operations.0.reversible', true);

    $this->getJson('/api/photon/v1/versioned-state/stale-draft?aggregateType=document&aggregateId=00000000-0000-7000-8000-000000000101')
        ->assertOk()
        ->assertJsonPath('staleDraft', null);

    $this->postJson('/api/photon/v1/versioned-state/commands', [
        'aggregateType' => 'publication',
        'aggregateId' => '00000000-0000-7000-8000-000000000501',
        'command' => 'publish',
    ])->assertStatus(422)
        ->assertJsonPath('code', 'versioned_state_command_endpoint_required');
});
