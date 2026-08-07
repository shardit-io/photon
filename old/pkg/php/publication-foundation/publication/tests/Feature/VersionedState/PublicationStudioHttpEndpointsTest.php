<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Init\Photon\VersionedState\EventStore;

function seedPublicationStudioRecord(string $publicationId = '00000000-0000-7000-8000-000000000601'): string
{
    DB::table('publication_entity_scopes')->insert([
        'publication_id' => $publicationId,
        'entity_code' => 'blog',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('publications')->insert([
        'id' => $publicationId,
        'entity_code' => 'blog',
        'slug' => 'studio-publication',
        'title' => 'Studio publication',
        'content' => json_encode(['type' => 'doc', 'content' => []], JSON_THROW_ON_ERROR),
        'current_payload' => json_encode([
            'primary_locale' => 'en',
            'translations' => [
                'en' => [
                    'title' => 'Studio publication',
                    'excerpt' => 'Excerpt',
                    'content' => ['type' => 'doc', 'content' => []],
                ],
            ],
        ], JSON_THROW_ON_ERROR),
        'draft_payload' => null,
        'release_payload' => null,
        'current_aggregate_version' => 1,
        'draft_aggregate_version' => null,
        'release_aggregate_version' => null,
        'draft_base_event_id' => null,
        'draft_stale_since' => null,
        'schema_version' => 1,
        'meta' => json_encode([], JSON_THROW_ON_ERROR),
        'status' => 'published',
        'published_at' => now(),
        'archived_at' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table(EventStore::TABLE)->insert([
        'event_id' => '00000000-0000-7000-8000-000000000602',
        'append_order' => 602,
        'aggregate_type' => 'publication',
        'aggregate_id' => $publicationId,
        'aggregate_version' => 1,
        'event_type' => 'Init\\Publication\\Events\\PublicationPublished',
        'schema_version' => 1,
        'payload' => json_encode([
            'publicationId' => $publicationId,
            'slug' => 'studio-publication',
            'payload' => ['primary_locale' => 'en'],
        ], JSON_THROW_ON_ERROR),
        'metadata' => json_encode(['actor' => 'Editor'], JSON_THROW_ON_ERROR),
        'parent_event_id' => null,
        'release_id' => null,
        'operation_id' => null,
        'correlation_id' => null,
        'effective_at' => '2026-06-01 10:00:00.000000',
        'recorded_at' => '2026-06-01 10:00:00.000000',
        'bumps_aggregate_version' => true,
    ]);

    return $publicationId;
}

it('mounts publication-owned Studio state and revision endpoints', function (): void {
    $this->withoutMiddleware();
    $publicationId = seedPublicationStudioRecord();

    withPublicationDocumentAccess(function () use ($publicationId): void {
        $this->getJson('/api/publication-studio/v1/publications/'.$publicationId.'/state')
            ->assertOk()
            ->assertJsonPath('publication.id', $publicationId)
            ->assertJsonPath('editorState.expected_aggregate_version', 1);

        $this->getJson('/api/publication-studio/v1/publications/'.$publicationId.'/revisions')
            ->assertOk()
            ->assertJsonPath('revisions.0.event_id', '00000000-0000-7000-8000-000000000602');
    }, static fn (string $documentKey): bool => $documentKey === 'publications.blog');
});

it('protects publication Studio endpoints through the publication authorizer', function (): void {
    $this->withoutMiddleware();
    $publicationId = seedPublicationStudioRecord();

    withPublicationDocumentAccess(function () use ($publicationId): void {
        $this->getJson('/api/publication-studio/v1/publications/'.$publicationId.'/state')
            ->assertForbidden();
    }, static fn (): bool => false);
});

it('exposes package-owned publication command endpoints behind validation', function (): void {
    $this->withoutMiddleware();
    $publicationId = seedPublicationStudioRecord();

    withPublicationDocumentAccess(function () use ($publicationId): void {
        $this->postJson('/api/publication-studio/v1/publications/'.$publicationId.'/draft', [
            'expected_aggregate_version' => 1,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['payload']);

        $this->postJson('/api/publication-studio/v1/publications/'.$publicationId.'/conflict/resolve', [
            'expected_aggregate_version' => 1,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['field_selections']);
    }, static fn (string $documentKey): bool => $documentKey === 'publications.blog');
});
