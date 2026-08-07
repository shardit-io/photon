<?php

declare(strict_types=1);

namespace Init\Photon\Pages\Support;

use Ramsey\Uuid\Uuid;

/**
 * Identity for the event-sourced shadow Document that mirrors a
 * profile-workspace page (A1/P3b).
 *
 * Profile pages have no native Document aggregate — they live in the profile
 * tree snapshot. To unlock per-page history + the draft/publish lifecycle in
 * the profile builder, each profile page reconciles onto a Document aggregate
 * whose identity is DERIVED (no extra mapping storage) from (profileId, pageKey):
 *
 *  - documentId  — deterministic UUIDv5, stable across saves and branches, so the
 *                  same page always resolves to the same aggregate.
 *  - pageKey     — namespaced (`profile:{profileId}:{pageKey}`). The public page
 *                  key (e.g. `home`) is shared across profiles and the default
 *                  workspace, which would collide on DocumentView.page_key (unique);
 *                  the namespace makes it unique per profile page. The projector
 *                  reuses this namespaced key as the unique `route` column value
 *                  (the shadow row is an editing/history mirror, not the public
 *                  routing table — the real route stays in document_payload).
 *
 * This is a single source of truth for that addressing, shared by
 * PhotonPageManager (writes), DocumentProjector (route column), and
 * ResolvePhotonPageController (metadataBaseline lookup).
 */
final class ProfileShadowDocument
{
    private const KEY_PREFIX = 'profile:';

    public static function documentId(string $profileId, string $pageKey): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, 'photon-profile-doc:'.$profileId.':'.$pageKey)->toString();
    }

    public static function pageKey(string $profileId, string $pageKey): string
    {
        return self::KEY_PREFIX.$profileId.':'.$pageKey;
    }

    public static function isShadowPageKey(string $pageKey): bool
    {
        return str_starts_with($pageKey, self::KEY_PREFIX);
    }
}
