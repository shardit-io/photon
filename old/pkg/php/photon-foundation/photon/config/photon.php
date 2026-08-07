<?php

use Init\Photon\Assets\PassthroughPhotonAssetResolver;
use Init\Photon\Authorization\DenyAllPhotonAuthorizer;
use Init\Photon\VersionedState\Benchmark\Scenarios\ProjectionLagScenario;
use Init\Photon\VersionedState\Benchmark\Scenarios\ReadLatencyScenario;
use Init\Photon\VersionedState\Benchmark\Scenarios\WriteLatencyScenario;
use Init\Photon\VersionedState\Pii\DatabaseKeyVaultDriver;
use Init\Photon\VersionedState\Testing\UpcasterFixtures\DocumentBodyAppliedFixture;
use Init\Photon\VersionedState\Testing\UpcasterFixtures\LegacyImportBypassFixture;
use Init\Photon\VersionedState\Testing\UpcasterFixtures\ReleasePublishedFixture;

return [
    'route_prefix' => 'api/photon/v1',
    'middleware' => ['api'],
    'manage_middleware' => ['auth:sanctum'],
    'profiles_route_prefix' => 'api/photon-profiles/v1',
    'profiles_middleware' => ['api'],
    'profiles_manage_middleware' => ['auth:sanctum'],
    'profiles_activation_key' => 'public-site',
    // A1/P3: route profile-workspace page saves onto the event-sourced Document
    // aggregate (per-page draft/publish/history in the profile builder) instead
    // of the direct documentStore->save + whole-tree snapshot path. Dark by
    // default — the branch-draft persistence ships first (P3a), the save-path
    // reconcile (P3b) reads this flag before it dispatches Document commands.
    'es_profile_pages' => env('PHOTON_ES_PROFILE_PAGES', false),
    // A1/P4-profile cutover lever — when on (AND es_profile_pages), profile-branch
    // pages report metadataBaseline.writable=true so the studio Document Bar exposes
    // the server DRAFT + discard lifecycle, scope-routed to the per-branch
    // photon_document_branch_drafts projection (never the live default-workspace
    // draft). Branch PUBLISH stays disabled in the studio until the branch-publish
    // slice lands (PublishDocumentHandler is not scope-correct yet). Default off.
    'profile_writable' => env('PHOTON_PROFILE_WRITABLE', false),
    // P4b — serve a profile page's body from the event-sourced shadow
    // DocumentBody instead of the tree, but ONLY when the shadow body is present
    // AND byte-equal to the tree body; otherwise the tree stays the source of
    // truth (any divergence/empty/error falls back to the tree, never a 503).
    // Requires es_profile_pages. Default off — a guarded transition toward the
    // tree storing only a page reference (P3c).
    'es_profile_body' => env('PHOTON_ES_PROFILE_BODY', false),
    // P3c (write-side) — additively stamp a page REFERENCE
    // ({documentId, bodyAggregateId, pinnedVersion, checksum, ...}) onto the
    // profile tree node as a sibling of the embedded document, pointing at the
    // event-sourced shadow Document/DocumentBody. The embedded body stays
    // authoritative; the reference is dormant metadata (nothing serves from it
    // yet) — the durable precondition for cutting the tree node to a reference
    // and reading the body from ES. Requires es_profile_pages. Default off.
    'es_profile_page_refs' => env('PHOTON_ES_PROFILE_PAGE_REFS', false),
    // P3c (drop) — the tree node stops carrying an embedded body once the
    // event-sourced shadow holds it. Two safe halves gate on this flag:
    //   (a) SERVE — a stripped/ref-only node (empty embedded blocks) with a
    //       resolvable shadow body is served from ES instead of the empty tree,
    //       so a dropped page never renders blank; and
    //   (b) BACKFILL strip — `photon:profile-body:reconcile --drop-embedded`
    //       physically removes the embedded blocks from a page's tree node, but
    //       ONLY after confirming the shadow DocumentBody snapshot is present and
    //       checksum-matches the stamped reference for the locale (never strip
    //       what ES cannot serve). The live save path still embeds (its strip is
    //       a later slice — stripping there races the best-effort post-commit
    //       reconcile). Requires es_profile_pages + es_profile_body +
    //       es_profile_page_refs (the strip enforces all four before touching a
    //       page, and refuses any page that localizes blocks to another locale).
    // RUNBOOK: once a page has been stripped, es_profile_pages AND es_profile_body
    // MUST stay on until that page is re-embedded by a live save — turning either
    // off makes the serve path return the now-empty tree node (blank page). Turning
    // OFF only es_profile_tree_refs_only is safe (the reference-checksum gate still
    // serves the ES body for a stripped node). Default off.
    'es_profile_tree_refs_only' => env('PHOTON_ES_PROFILE_TREE_REFS_ONLY', false),
    // A1/P4-profile Slice 4 — per-branch SERVE switch. When on (AND es_profile_body
    // AND es_profile_pages), a profile-branch request whose branch has a PUBLISHED ES
    // surface (a branch publish landed published_body_descriptor on the per-branch
    // photon_document_branch_drafts row) is served THAT branch's body, so a branch
    // publish changes what THAT branch serves WITHOUT affecting the default workspace
    // or other branches (the branch body is a per-branch DocumentBody resolved by
    // aggregate id, never via the shadow's shared body_ref). Unlike the byte-equal
    // P4b/P3c-read transition, this is a DIVERGENT switch (ES may differ from the
    // tree) — hence its own flag. Guarded: serves the branch body ONLY when a
    // published branch body exists AND its exact-locale snapshot resolves to
    // non-empty blocks; else falls through to the shadow/tree serve (never blank,
    // never 503). DORMANT until a producer captures the branch body (the studio Save
    // draft does not send a body snapshot yet) and the live-save path is reconciled.
    // Default off.
    'es_profile_branch_serve' => env('PHOTON_ES_PROFILE_BRANCH_SERVE', false),
    // A1/P4-profile live-save reconcile (Option A — additive dark branch-draft
    // PRODUCER). When on (AND es_profile_pages), a profile-branch page SAVE on a
    // NON-main branch additively records an ES branch draft (SaveDocumentDraft with
    // scopeId=branch:{profileId}:{branch}) AFTER the authoritative tree commit, in
    // the same post-commit best-effort wrapper as the body mirror — so editing (not
    // just the Document Bar) flows through the versioned aggregate. The tree commit
    // stays the source of truth and is untouched; the branch draft is DARK shadow
    // state (nothing serves it until es_profile_branch_serve is independently
    // flipped — this flag is the missing PRODUCER for that dormant read switch).
    // The body half rides es_draft_body (provisionDraftBody self-gates: off → a
    // metadata-only branch draft). main is excluded (it goes live via the tree, so a
    // main branch draft has no publish semantics). Default OFF → byte-identical to
    // today (no extra event, no row, no read-path change; every edit stays live).
    'es_profile_branch_draft' => env('PHOTON_ES_PROFILE_BRANCH_DRAFT', false),
    // A1/P5 — per-draft BODY on the event-sourced page lifecycle. A page draft can
    // carry a body that lives in a SEPARATE DocumentBody aggregate (dark — the serve
    // path keeps reading the published body_ref, so a draft body never changes what
    // is served). On PUBLISH, when the draft points at a distinct body aggregate, an
    // additional DocumentBodyRebound re-points body_ref at it so the published body
    // becomes the draft's body. Default OFF: with the flag off publish appends no
    // rebound and the lifecycle is byte-identical to today. RUNBOOK: if this is
    // turned off after a draft body exists but before publish, the draft body is
    // silently dropped (served body stays on the published aggregate — safe, no
    // serve regression) and the draft aggregate is orphaned until GC. The draft-body
    // WRITE path (saveDraft accepting a bodySnapshot) lands in a later slice; today
    // no caller provisions a distinct draft body, so the flag is a no-op in prod.
    'es_draft_body' => env('PHOTON_ES_DRAFT_BODY', false),
    // Page draft -> publish -> discard -> conflict lifecycle studio API
    // (default workspace). Registered at `api/<prefix>` so the Next module
    // endpoints (declared without /api) resolve through the shared transport.
    'page_studio_api' => [
        'enabled' => true,
        'prefix' => 'page-studio/v1',
        'name_prefix' => 'photon.page-studio.',
        // Defaults (when unset) to ['api', ...manage_middleware]; declared here
        // so host apps can override the gate without touching the provider.
        'middleware' => null,
    ],
    'authorizer' => DenyAllPhotonAuthorizer::class,
    'asset_resolver' => PassthroughPhotonAssetResolver::class,
    'asset_collection' => 'photon-assets',
    'asset_disk' => env('PHOTON_ASSET_DISK', config('filesystems.default')),
    'temporal' => [
        'web_url' => env('PHOTON_TEMPORAL_WEB_URL'),
    ],
    'localization_manifest' => [],
    'documents' => [],
    'integrations' => [],
    'pages' => [
        'collaboration' => [
            'cache_store' => env('PHOTON_PAGE_COLLAB_CACHE_STORE', config('cache.default', 'array')),
            'offline_after_ms' => (int) env('PHOTON_PAGE_COLLAB_OFFLINE_AFTER_MS', 15000),
            'session_ttl_seconds' => (int) env('PHOTON_PAGE_COLLAB_SESSION_TTL_SECONDS', 86400),
            'signing_key' => env('PHOTON_PAGE_COLLAB_SIGNING_KEY'),
        ],
    ],
    'profile_templates' => [
        'seed_path' => null,
    ],
    'versioned_state' => [
        'snapshot_threshold' => 100,
        'snapshots' => [
            'schedule' => [
                'take' => [],
                'prune' => [
                    'keep_days' => (int) env('PHOTON_SNAPSHOT_PRUNE_KEEP_DAYS', 30),
                    'cadence' => env('PHOTON_SNAPSHOT_PRUNE_CADENCE', 'daily'),
                ],
                'validate' => [
                    'limit' => (int) env('PHOTON_SNAPSHOT_VALIDATE_LIMIT', 100),
                    'cadence' => env('PHOTON_SNAPSHOT_VALIDATE_CADENCE', 'hourly'),
                ],
            ],
        ],
        'upcaster_fixtures' => [
            ReleasePublishedFixture::class,
            DocumentBodyAppliedFixture::class,
            LegacyImportBypassFixture::class,
        ],
        'temporal' => [
            'address' => env('PHOTON_TEMPORAL_ADDRESS', ''),
            'namespace' => env('PHOTON_TEMPORAL_NAMESPACE', 'default'),
            'task_queue' => env('PHOTON_TEMPORAL_TASK_QUEUE', 'default'),
            'tls' => env('PHOTON_TEMPORAL_TLS', false),
            'search_attributes_enabled' => env('PHOTON_TEMPORAL_SA_ENABLED', false),
            'reconnect' => [
                'max_attempts' => (int) env('PHOTON_TEMPORAL_RECONNECT_MAX', 5),
                'base_delay_ms' => (int) env('PHOTON_TEMPORAL_RECONNECT_DELAY_MS', 200),
            ],
        ],
        'pii' => [
            'driver' => env('PHOTON_PII_DRIVER', DatabaseKeyVaultDriver::class),
        ],
        'audit' => [
            'console_export_enabled' => env('PHOTON_AUDIT_EXPORT_CONSOLE_ENABLED', false),
        ],
        'files' => [
            'driver' => env('PHOTON_BLOB_DRIVER', 's3'),
            'staging_disk' => env('PHOTON_BLOB_STAGING_DISK', config('filesystems.default')),
            'permanent_disk' => env('PHOTON_BLOB_PERMANENT_DISK', config('filesystems.default')),
            'staging_prefix' => env('PHOTON_BLOB_STAGING_PREFIX', 'staging'),
            'permanent_prefix' => env('PHOTON_BLOB_PERMANENT_PREFIX', 'permanent'),
            'cdn_base_url' => env('PHOTON_BLOB_CDN_BASE_URL'),
            'staging_ttl_minutes' => (int) env('PHOTON_BLOB_STAGING_TTL_MINUTES', 1440),
        ],
        'partitions' => [
            'rotation_driver' => env('PHOTON_EVENT_PARTITION_ROTATION_DRIVER', 'sync'),
            'keep_future_months' => (int) env('PHOTON_EVENT_PARTITION_KEEP_FUTURE_MONTHS', 1),
            'archive_after_years' => (int) env('PHOTON_EVENT_PARTITION_ARCHIVE_AFTER_YEARS', 2),
            'purge_after_years' => (int) env('PHOTON_EVENT_PARTITION_PURGE_AFTER_YEARS', 7),
            'archive_storage' => [
                'disk' => env('PHOTON_EVENT_PARTITION_ARCHIVE_DISK', config('filesystems.default')),
                'prefix' => env('PHOTON_EVENT_PARTITION_ARCHIVE_PREFIX', 'photon-events/monthly'),
                'storage_class' => env('PHOTON_EVENT_PARTITION_ARCHIVE_STORAGE_CLASS', 'GLACIER'),
            ],
            'health' => [
                'stale_after_minutes' => (int) env('PHOTON_EVENT_PARTITION_STALE_AFTER_MINUTES', 180),
            ],
        ],
        'async' => [
            'lease_seconds' => (int) env('PHOTON_ASYNC_OUTBOX_LEASE_SECONDS', 30),
            'retry_delay_seconds' => (int) env('PHOTON_ASYNC_OUTBOX_RETRY_DELAY_SECONDS', 1),
            'max_attempts' => (int) env('PHOTON_ASYNC_OUTBOX_MAX_ATTEMPTS', 5),
            'dispatch_drain_job' => env('PHOTON_ASYNC_OUTBOX_DISPATCH_JOB', true),
            'drain_job_limit' => (int) env('PHOTON_ASYNC_OUTBOX_DRAIN_JOB_LIMIT', 100),
            'queue' => env('PHOTON_ASYNC_OUTBOX_QUEUE', 'default'),
        ],
        'releases' => [
            'failure_notifications' => [
                'recipient' => env('PHOTON_RELEASE_FAILURE_RECIPIENT'),
            ],
        ],
        'rebuild' => [
            'definitions' => [],
            'stalled_iterations' => (int) env('PHOTON_REBUILD_STALLED_ITERATIONS', 10),
            'max_duration_seconds' => (int) env('PHOTON_REBUILD_MAX_DURATION_SECONDS', 14400),
            'swap_lag_ms' => (int) env('PHOTON_REBUILD_SWAP_LAG_MS', 100),
            'lag_sample_ttl_seconds' => (int) env('PHOTON_REBUILD_LAG_TTL_SECONDS', 300),
            'throttle_lease_seconds' => (int) env('PHOTON_REBUILD_THROTTLE_LEASE_SECONDS', 900),
            'snapshot_validation' => [
                'limit' => (int) env('PHOTON_REBUILD_SNAPSHOT_VALIDATION_LIMIT', 100),
            ],
        ],
        'telemetry' => [
            'enabled' => env('PHOTON_TELEMETRY_ENABLED', false),
            // Active exporter: 'noop' | 'otlp' | 'inmemory' (test-only).
            'exporter' => env('PHOTON_TELEMETRY_EXPORTER', 'noop'),
            'service_name' => env('OTEL_SERVICE_NAME', 'photon'),
            'otlp' => [
                'endpoint' => env('OTEL_EXPORTER_OTLP_ENDPOINT', 'http://jaeger:4318'),
                'protocol' => env('OTEL_EXPORTER_OTLP_PROTOCOL', 'http/protobuf'),
                'headers' => env('OTEL_EXPORTER_OTLP_HEADERS', ''),
            ],
            'sampler' => env('OTEL_TRACES_SAMPLER', 'parent_based'),
            'sampler_ratio' => (float) env('OTEL_TRACES_SAMPLER_ARG', 1.0),
        ],
        'perf_budget' => [
            // FQCNs of BenchmarkScenario implementations executed by
            // `php artisan photon:perf:budget`. Host apps may append
            // project-specific scenarios.
            'scenarios' => [
                WriteLatencyScenario::class,
                ReadLatencyScenario::class,
                ProjectionLagScenario::class,
            ],
            // Iterations applied per scenario. Tunable from CI.
            'iterations' => (int) env('PHOTON_PERF_BUDGET_ITERATIONS', 80),
            // Latest JSON artifact consumed by the Filament performance dashboard.
            'artifact_path' => env('PHOTON_PERF_BUDGET_ARTIFACT_PATH', storage_path('app/photon/perf-budget.json')),
            'artifact_stale_after_seconds' => (int) env('PHOTON_PERF_BUDGET_ARTIFACT_STALE_AFTER_SECONDS', 86400),
        ],
    ],
    'profile_seeding' => [
        'enabled' => false,
        'name' => null,
        'key' => null,
        'activate' => false,
        'source' => [
            'type' => 'preset',
            'source_id' => null,
        ],
    ],
];
