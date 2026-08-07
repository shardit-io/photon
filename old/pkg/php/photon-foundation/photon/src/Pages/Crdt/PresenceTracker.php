<?php

declare(strict_types=1);

namespace Init\Photon\Pages\Crdt;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Support\Str;

final class PresenceTracker
{
    public function __construct(
        private readonly CacheFactory $cache,
    ) {}

    /**
     * @param  array{id?: string, type?: string, label?: string}  $actor
     * @return array<string, mixed>
     */
    public function issueSession(
        string $pageKey,
        string $documentId,
        string $bodyAggregateId,
        string $locale,
        array $actor,
    ): array {
        $normalizedLocale = $this->normalizeLocale($locale);
        $roomId = $this->roomId($bodyAggregateId, $normalizedLocale);
        $sessionId = (string) Str::uuid7();

        return [
            'provider' => [
                'kind' => 'broadcast-channel',
                'room' => $roomId,
                'token' => $this->signSession([
                    'page_key' => $pageKey,
                    'document_id' => $documentId,
                    'body_aggregate_id' => $bodyAggregateId,
                    'locale' => $normalizedLocale,
                    'room_id' => $roomId,
                    'actor' => $this->normalizeActor($actor),
                ]),
                'rejoinPolicy' => 'session-authoritative-lww',
            ],
            'body' => [
                'documentId' => $documentId,
                'bodyAggregateId' => $bodyAggregateId,
                'locale' => $normalizedLocale,
                'countedEventAggregate' => 'document_body',
            ],
            'presence' => [
                'self' => [
                    ...$this->normalizeActor($actor),
                    'sessionId' => $sessionId,
                ],
                'initialParticipants' => $this->participants($roomId),
                'offlineAfterMs' => $this->offlineAfterMs(),
                'showEditingTarget' => true,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>|null  $target
     * @param  array<string, mixed>|null  $cursor
     * @return array<int, array<string, mixed>>
     */
    public function connect(
        string $sessionToken,
        string $sessionId,
        ?string $editingTarget = null,
        ?array $target = null,
        ?array $cursor = null,
    ): array {
        $session = $this->verifySession($sessionToken);
        $roomId = (string) $session['room_id'];
        $participants = $this->readRoom($roomId);
        $now = CarbonImmutable::now()->toISOString();
        $normalizedEditingTarget = $this->normalizeEditingTarget($editingTarget);
        $normalizedTarget = $this->normalizeTarget($target, $normalizedEditingTarget);

        $participants[$sessionId] = [
            'sessionId' => $sessionId,
            'actor' => $session['actor'],
            'editingTarget' => $normalizedEditingTarget ?? ($normalizedTarget['label'] ?? null),
            'target' => $normalizedTarget,
            'cursor' => $this->normalizeCursor($cursor, $normalizedTarget),
            'status' => 'online',
            'joinedAt' => $participants[$sessionId]['joinedAt'] ?? $now,
            'lastSeenAt' => $now,
        ];

        $this->writeRoom($roomId, $participants);

        return $this->participants($roomId);
    }

    /**
     * @param  array<string, mixed>|null  $target
     * @param  array<string, mixed>|null  $cursor
     * @return array<int, array<string, mixed>>
     */
    public function heartbeat(
        string $sessionToken,
        string $sessionId,
        ?string $editingTarget = null,
        ?array $target = null,
        ?array $cursor = null,
    ): array {
        return $this->connect($sessionToken, $sessionId, $editingTarget, $target, $cursor);
    }

    public function disconnect(string $sessionToken, string $sessionId): void
    {
        $session = $this->verifySession($sessionToken);
        $roomId = (string) $session['room_id'];
        $participants = $this->readRoom($roomId);

        unset($participants[$sessionId]);

        $this->writeRoom($roomId, $participants);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function participants(string $roomId): array
    {
        return array_values($this->readRoom($roomId));
    }

    public function roomId(string $bodyAggregateId, string $locale): string
    {
        return sprintf(
            'document-body:%s:%s',
            trim($bodyAggregateId),
            $this->normalizeLocale($locale),
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function signSession(array $payload): string
    {
        $issuedAt = CarbonImmutable::now();
        $encodedPayload = $this->base64UrlEncode(json_encode([
            ...$payload,
            'issued_at' => $issuedAt->toISOString(),
            'expires_at' => $issuedAt
                ->addSeconds($this->sessionTtlSeconds())
                ->toISOString(),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        $signature = hash_hmac(
            'sha256',
            $encodedPayload,
            $this->signingKey(),
        );

        return sprintf('%s.%s', $encodedPayload, $signature);
    }

    /**
     * @return array<string, mixed>
     */
    private function verifySession(string $sessionToken): array
    {
        [$encodedPayload, $signature] = array_pad(explode('.', $sessionToken, 2), 2, null);

        if (! is_string($encodedPayload) || ! is_string($signature)) {
            abort(422, 'The collaboration session token is malformed.');
        }

        $expected = hash_hmac('sha256', $encodedPayload, $this->signingKey());

        if (! hash_equals($expected, $signature)) {
            abort(403, 'The collaboration session token is invalid.');
        }

        $payload = json_decode(
            $this->base64UrlDecode($encodedPayload),
            true,
            flags: JSON_THROW_ON_ERROR,
        );

        if (! is_array($payload)) {
            abort(422, 'The collaboration session token payload is invalid.');
        }

        $expiresAt = is_string($payload['expires_at'] ?? null)
            ? CarbonImmutable::parse($payload['expires_at'])
            : null;

        if ($expiresAt === null || $expiresAt->isPast()) {
            abort(419, 'The collaboration session expired. Refresh the page and rejoin.');
        }

        return $payload;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function readRoom(string $roomId): array
    {
        $participants = $this->cache
            ->store($this->cacheStore())
            ->get($this->cacheKey($roomId), []);

        if (! is_array($participants)) {
            return [];
        }

        $cutoff = CarbonImmutable::now()
            ->subMilliseconds($this->offlineAfterMs())
            ->toISOString();

        $filtered = array_filter(
            $participants,
            static function (mixed $participant) use ($cutoff): bool {
                return is_array($participant)
                    && is_string($participant['lastSeenAt'] ?? null)
                    && $participant['lastSeenAt'] >= $cutoff;
            },
        );

        if (count($filtered) !== count($participants)) {
            $this->writeRoom($roomId, $filtered);
        }

        return array_map(
            fn (array $participant): array => [
                'sessionId' => (string) ($participant['sessionId'] ?? ''),
                'actor' => $participant['actor'] ?? [
                    'id' => 'user',
                    'type' => 'user',
                    'label' => 'User',
                ],
                'editingTarget' => $participant['editingTarget'] ?? null,
                'target' => is_array($participant['target'] ?? null) ? $participant['target'] : null,
                'cursor' => is_array($participant['cursor'] ?? null) ? $participant['cursor'] : null,
                'status' => 'online',
                'joinedAt' => $participant['joinedAt'] ?? null,
                'lastSeenAt' => $participant['lastSeenAt'],
            ],
            $filtered,
        );
    }

    /**
     * @param  array<string, array<string, mixed>>  $participants
     */
    private function writeRoom(string $roomId, array $participants): void
    {
        $ttlSeconds = max(1, (int) ceil($this->offlineAfterMs() / 1000));

        $this->cache
            ->store($this->cacheStore())
            ->put($this->cacheKey($roomId), $participants, $ttlSeconds);
    }

    /**
     * @param  array{id?: string, type?: string, label?: string}  $actor
     * @return array{id: string, type: string, label: string}
     */
    private function normalizeActor(array $actor): array
    {
        $id = is_string($actor['id'] ?? null) && trim($actor['id']) !== ''
            ? trim($actor['id'])
            : 'user';
        $type = is_string($actor['type'] ?? null) && trim($actor['type']) !== ''
            ? trim($actor['type'])
            : 'user';
        $label = is_string($actor['label'] ?? null) && trim($actor['label']) !== ''
            ? trim($actor['label'])
            : 'User';

        return [
            'id' => $id,
            'type' => $type,
            'label' => $label,
        ];
    }

    private function normalizeLocale(string $locale): string
    {
        $normalized = trim(strtolower($locale));

        return $normalized === '' ? 'en' : $normalized;
    }

    private function normalizeEditingTarget(?string $editingTarget): ?string
    {
        if (! is_string($editingTarget)) {
            return null;
        }

        $normalized = trim($editingTarget);

        return $normalized === '' ? null : Str::limit($normalized, 120, '');
    }

    /**
     * @param  array<string, mixed>|null  $target
     * @return array<string, mixed>|null
     */
    private function normalizeTarget(?array $target, ?string $fallbackLabel = null): ?array
    {
        if (! is_array($target)) {
            return $fallbackLabel === null
                ? null
                : [
                    'kind' => 'custom',
                    'label' => $fallbackLabel,
                ];
        }

        $kind = is_string($target['kind'] ?? null) ? trim((string) $target['kind']) : 'custom';
        $allowedKinds = ['block', 'field', 'page', 'site', 'custom'];

        if (! in_array($kind, $allowedKinds, true)) {
            $kind = 'custom';
        }

        $label = is_string($target['label'] ?? null)
            ? $this->normalizeEditingTarget((string) $target['label'])
            : $fallbackLabel;

        if ($label === null) {
            return null;
        }

        $normalized = [
            'kind' => $kind,
            'label' => $label,
        ];

        foreach (['blockId', 'fieldPath', 'path'] as $key) {
            if (! is_string($target[$key] ?? null)) {
                continue;
            }

            $value = trim((string) $target[$key]);

            if ($value !== '') {
                $normalized[$key] = Str::limit($value, 255, '');
            }
        }

        return $normalized;
    }

    /**
     * @param  array<string, mixed>|null  $cursor
     * @param  array<string, mixed>|null  $fallbackTarget
     * @return array<string, mixed>|null
     */
    private function normalizeCursor(?array $cursor, ?array $fallbackTarget): ?array
    {
        if (! is_array($cursor) && $fallbackTarget === null) {
            return null;
        }

        $target = is_array($cursor['target'] ?? null)
            ? $this->normalizeTarget($cursor['target'])
            : $fallbackTarget;

        if ($target === null) {
            return null;
        }

        $updatedAt = is_array($cursor) && is_string($cursor['updatedAt'] ?? null)
            ? trim((string) $cursor['updatedAt'])
            : '';

        return [
            'target' => $target,
            'updatedAt' => $updatedAt !== '' ? Str::limit($updatedAt, 64, '') : CarbonImmutable::now()->toISOString(),
        ];
    }

    private function cacheKey(string $roomId): string
    {
        return sprintf('photon:pages:presence:%s', $roomId);
    }

    private function cacheStore(): string
    {
        return (string) config('photon.pages.collaboration.cache_store', config('cache.default', 'array'));
    }

    private function offlineAfterMs(): int
    {
        return max(1000, (int) config('photon.pages.collaboration.offline_after_ms', 15000));
    }

    private function sessionTtlSeconds(): int
    {
        return max(
            60,
            (int) config(
                'photon.pages.collaboration.session_ttl_seconds',
                86400,
            ),
        );
    }

    private function signingKey(): string
    {
        $configured = trim((string) config('photon.pages.collaboration.signing_key', ''));

        if ($configured !== '') {
            return $configured;
        }

        return hash('sha256', (string) config('app.key', 'photon-pages-collaboration'));
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $value): string
    {
        $padding = strlen($value) % 4;

        if ($padding > 0) {
            $value .= str_repeat('=', 4 - $padding);
        }

        $decoded = base64_decode(strtr($value, '-_', '+/'), true);

        if ($decoded === false) {
            abort(422, 'The collaboration session token payload is malformed.');
        }

        return $decoded;
    }
}
