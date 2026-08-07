<?php

declare(strict_types=1);

use Illuminate\Support\Str;
use Init\Photon\Pages\Aggregates\Document;
use Init\Photon\Pages\Commands\CreateDocument;
use Init\Photon\Pages\Support\ProfileShadowDocument;
use Init\Photon\Pages\Views\DocumentView;
use Init\Photon\VersionedState\CommandBus;

/**
 * A1/P3b — event-sourced shadow Document identity + the unique-column collision
 * fix, proven without profile infrastructure.
 *
 * Profile pages reconcile onto a Document aggregate whose identity is derived
 * from (profileId, pageKey). Because DocumentView.page_key AND route are unique,
 * many profiles sharing a real route (e.g. `/about`) would collide — the shadow
 * row namespaces both columns while keeping the real route in document_payload.
 */
it('derives stable, namespaced, collision-distinct identity', function (): void {
    $id = ProfileShadowDocument::documentId('p1', 'page:home');

    expect($id)->toBe(ProfileShadowDocument::documentId('p1', 'page:home')) // deterministic
        ->and($id)->not->toBe(ProfileShadowDocument::documentId('p2', 'page:home')) // profile-distinct
        ->and($id)->not->toBe(ProfileShadowDocument::documentId('p1', 'page:about')) // page-distinct
        ->and($id)->toMatch('/^[0-9a-f]{8}-[0-9a-f]{4}-5[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i'); // valid UUIDv5

    expect(ProfileShadowDocument::pageKey('p1', 'page:home'))->toBe('profile:p1:page:home')
        ->and(ProfileShadowDocument::isShadowPageKey('profile:p1:page:home'))->toBeTrue()
        ->and(ProfileShadowDocument::isShadowPageKey('page:home'))->toBeFalse();
});

it('lets profile shadow docs share a real route without colliding on the unique route column', function (): void {
    $bus = app(CommandBus::class);

    // A default-workspace page that genuinely owns the public route /about.
    $bus->dispatch(new CreateDocument(
        documentId: (string) Str::uuid7(),
        pageKey: 'page:about',
        documentPayload: ['id' => 'about', 'name' => 'About', 'route' => '/about', 'blocks' => []],
        bodyAggregateId: (string) Str::uuid7(),
        bodyReferenceId: (string) Str::uuid7(),
    ));

    // Two profiles each mirror their own /about page — same real route. Without
    // namespacing the second insert would violate the unique route constraint.
    foreach (['profile-a', 'profile-b'] as $profile) {
        $bus->dispatch(new CreateDocument(
            documentId: ProfileShadowDocument::documentId($profile, 'page:about'),
            pageKey: ProfileShadowDocument::pageKey($profile, 'page:about'),
            documentPayload: ['id' => 'about', 'name' => 'About', 'route' => '/about', 'blocks' => []],
            bodyAggregateId: (string) Str::uuid7(),
            bodyReferenceId: (string) Str::uuid7(),
        ));
    }

    $shadow = DocumentView::query()->whereKey(ProfileShadowDocument::documentId('profile-a', 'page:about'))->first();

    expect($shadow)->not->toBeNull()
        // route COLUMN namespaced (unique), real route preserved in the payload…
        ->and($shadow->route)->toBe('profile:profile-a:page:about')
        ->and($shadow->document_payload['route'] ?? null)->toBe('/about')
        // …body link present → satisfies the resolve controller's metadataBaseline precondition.
        ->and($shadow->body_aggregate_id)->not->toBeNull()
        ->and($shadow->status)->toBe(Document::STATUS_PUBLISHED);

    // All three coexist; only the default page owns the real public route.
    expect(DocumentView::query()->count())->toBe(3)
        ->and(DocumentView::query()->where('route', '/about')->count())->toBe(1);
});
