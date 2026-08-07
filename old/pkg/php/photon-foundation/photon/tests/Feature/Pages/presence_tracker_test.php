<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Config;
use Init\Photon\Contracts\PhotonMutationAccess;
use Init\Photon\Pages\Crdt\PresenceTracker;

beforeEach(function (): void {
    Config::set('cache.default', 'array');
    Config::set('photon.pages.collaboration.cache_store', 'array');
    Config::set('photon.pages.collaboration.offline_after_ms', 15000);
    Config::set('photon.pages.collaboration.signing_key', 'presence-test-signing-key');
    Config::set('photon.pages.collaboration.session_ttl_seconds', 3600);
    app()->instance(PhotonMutationAccess::class, new class implements PhotonMutationAccess
    {
        public function authorize(string $documentKey): string
        {
            return 'Presence Test Editor';
        }
    });
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

it('replaces the same session presence record on reconnect and prunes it on disconnect', function (): void {
    $tracker = app(PresenceTracker::class);
    $session = $tracker->issueSession(
        pageKey: 'page:presence-demo',
        documentId: 'document-1',
        bodyAggregateId: 'body-1',
        locale: 'en',
        actor: [
            'id' => 'editor-1',
            'type' => 'user',
            'label' => 'Casey',
        ],
    );

    $participants = $tracker->connect(
        $session['provider']['token'],
        'session-1',
        'Editing hero title',
        [
            'kind' => 'block',
            'label' => 'Editing hero block',
            'blockId' => 'hero',
            'path' => 'hero',
        ],
        [
            'target' => [
                'kind' => 'block',
                'label' => 'Editing hero block',
                'blockId' => 'hero',
            ],
            'updatedAt' => '2026-06-08T10:00:00.000Z',
        ],
    );

    expect($participants)->toHaveCount(1)
        ->and($participants[0]['editingTarget'])->toBe('Editing hero title')
        ->and($participants[0]['target']['kind'])->toBe('block')
        ->and($participants[0]['target']['blockId'])->toBe('hero')
        ->and($participants[0]['cursor']['target']['blockId'])->toBe('hero');

    $updated = $tracker->heartbeat(
        $session['provider']['token'],
        'session-1',
        'Editing page name',
        [
            'kind' => 'page',
            'label' => 'Editing page name',
            'fieldPath' => 'page.name',
            'path' => 'page.name',
        ],
    );

    expect($updated)->toHaveCount(1)
        ->and($updated[0]['editingTarget'])->toBe('Editing page name')
        ->and($updated[0]['target']['kind'])->toBe('page')
        ->and($updated[0]['target']['fieldPath'])->toBe('page.name');

    $roomId = $session['provider']['room'];

    expect($tracker->participants($roomId))->toHaveCount(1);

    $tracker->disconnect($session['provider']['token'], 'session-1');

    expect($tracker->participants($roomId))->toBe([]);
});

it('keeps simultaneous sessions for the same actor separate inside one room', function (): void {
    $tracker = app(PresenceTracker::class);
    $session = $tracker->issueSession(
        pageKey: 'page:presence-demo',
        documentId: 'document-1',
        bodyAggregateId: 'body-1',
        locale: 'en',
        actor: [
            'id' => 'editor-1',
            'type' => 'user',
            'label' => 'Casey',
        ],
    );

    $tracker->connect($session['provider']['token'], 'session-a', 'Editing title');
    $participants = $tracker->connect(
        $session['provider']['token'],
        'session-b',
        'Editing eyebrow',
    );

    expect($participants)->toHaveCount(2)
        ->and(collect($participants)->pluck('sessionId')->all())
        ->toBe(['session-a', 'session-b']);
});

it('prunes stale presence sessions when a room is read', function (): void {
    CarbonImmutable::setTestNow('2026-06-08 10:00:00');
    Config::set('photon.pages.collaboration.offline_after_ms', 1000);

    $tracker = app(PresenceTracker::class);
    $session = $tracker->issueSession(
        pageKey: 'page:presence-demo',
        documentId: 'document-1',
        bodyAggregateId: 'body-1',
        locale: 'en',
        actor: [
            'id' => 'editor-1',
            'type' => 'user',
            'label' => 'Casey',
        ],
    );

    $tracker->connect($session['provider']['token'], 'session-stale', 'Editing hero');

    CarbonImmutable::setTestNow('2026-06-08 10:00:02');

    expect($tracker->participants($session['provider']['room']))->toBe([]);
});

it('returns structured target and cursor participants from the heartbeat endpoint', function (): void {
    $tracker = app(PresenceTracker::class);
    $session = $tracker->issueSession(
        pageKey: 'page:presence-demo',
        documentId: 'document-1',
        bodyAggregateId: 'body-1',
        locale: 'en',
        actor: [
            'id' => 'editor-1',
            'type' => 'user',
            'label' => 'Casey',
        ],
    );

    $this->postJson('/api/photon/v1/pages/page%3Apresence-demo/presence', [
        'sessionToken' => $session['provider']['token'],
        'sessionId' => 'session-http',
        'action' => 'heartbeat',
        'target' => [
            'kind' => 'block',
            'label' => 'Editing block hero',
            'blockId' => 'hero',
            'path' => 'hero',
        ],
        'cursor' => [
            'target' => [
                'kind' => 'block',
                'label' => 'Editing block hero',
                'blockId' => 'hero',
            ],
            'updatedAt' => '2026-06-08T10:00:00.000Z',
        ],
    ])
        ->assertOk()
        ->assertJsonPath('participants.0.sessionId', 'session-http')
        ->assertJsonPath('participants.0.editingTarget', 'Editing block hero')
        ->assertJsonPath('participants.0.target.kind', 'block')
        ->assertJsonPath('participants.0.target.blockId', 'hero')
        ->assertJsonPath('participants.0.cursor.target.blockId', 'hero');
});

it('rejects invalid presence session tokens through the endpoint', function (): void {
    $this->postJson('/api/photon/v1/pages/page%3Apresence-demo/presence', [
        'sessionToken' => 'invalid.token',
        'sessionId' => 'session-http',
        'action' => 'heartbeat',
    ])->assertForbidden();
});

it('authorizes presence heartbeat against the page key', function (): void {
    app()->instance(PhotonMutationAccess::class, new class implements PhotonMutationAccess
    {
        public function authorize(string $documentKey): string
        {
            abort(403, 'Blocked for test.');
        }
    });

    $tracker = app(PresenceTracker::class);
    $session = $tracker->issueSession(
        pageKey: 'page:presence-demo',
        documentId: 'document-1',
        bodyAggregateId: 'body-1',
        locale: 'en',
        actor: [
            'id' => 'editor-1',
            'type' => 'user',
            'label' => 'Casey',
        ],
    );

    $this->postJson('/api/photon/v1/pages/page%3Apresence-demo/presence', [
        'sessionToken' => $session['provider']['token'],
        'sessionId' => 'session-http',
        'action' => 'heartbeat',
    ])->assertForbidden();
});
