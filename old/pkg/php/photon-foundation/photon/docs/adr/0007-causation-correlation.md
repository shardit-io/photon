# ADR 0007 — Causation / correlation / command-id triad

- Status: Accepted (binding for every event in v1)
- Date: 2026-05-03
- Initiative: Photon versioned-state v1
- Source of truth: [versioned-state.md](../../../../../../ws/apps/photon/todo/versioned-state.md) (design doc)

## Context

Distributed event-sourced systems become unobservable without
correlation metadata. Adding the triad early is cheap; retrofitting it
later is archaeology. Photon spans HTTP requests, queue jobs, Filament
forms, and Temporal workflows — every one of these is a context where
events can originate, and they all need to thread back to a single
human-meaningful request.

## Decision

Every event in `photon_events.metadata` carries the following fields:

| Field            | Meaning                                                                                |
| ---------------- | -------------------------------------------------------------------------------------- |
| `command_id`     | UUID v7. The command that produced this event.                                         |
| `causation_id`   | UUID v7 of the **prior event** that triggered this event's command (or `null` at root).|
| `correlation_id` | UUID v7. Stable across an entire request / workflow / saga.                            |
| `actor`          | `{ kind: 'user'|'system'|'workflow', id: string|null }`.                               |
| `parent_event_id`| Same as `causation_id` for the most-recent ancestor; included for fast linking.        |

Additional metadata fields defined by sibling ADRs:

- `is_internal: true` — system-emitted event (ADR 0008 — does not
  bump aggregate version).
- `is_correction: true` — correction event (ADR 0008).
- `corrects_event_id` — pointer for correction events (ADR 0008).
- `legacy_source`, `imported_at`, `original_record_id`,
  `is_legacy: true` — legacy data import (ADR 0010).
- `pii_subject_id` — subject whose key encrypts PII fields (ADR 0005).

### Origin rules

- **HTTP request middleware** generates `correlation_id` once per
  request and attaches it to the request scope. Every command
  dispatched in that request inherits it.
- **CommandBus** generates `command_id` per command, sets
  `causation_id` from the most recently appended event in the
  current command-handling unit (or `null`), copies
  `correlation_id` from request/workflow scope.
- **Temporal workflows** inherit `correlation_id` from the parent
  command, expose it as a Temporal **search attribute**, and pass it
  to every activity. Commands spawned from workflows carry
  `causation_id = <last event id from this workflow>`.
- **Console / artisan** entry points generate a fresh
  `correlation_id` per invocation.

### Search attributes (Temporal)

- `correlation_id` and `command_id` are registered as Temporal search
  attributes on every workflow start. This enables Web UI filtering
  and audit traversal across PHP and Temporal sides.

### Audit surfacing

- AuditQuery (Phase 13) lets ops drill from a single
  `correlation_id` to the full chain of events, commands, and
  workflows. The 3-click contract (`ac-9`) depends on this triad.

## Consequences

- Adding an event without all five core fields is a build-time error
  (event base class enforces it).
- Logs / OpenTelemetry spans carry `correlation_id` so Postgres,
  Temporal, and request logs cross-reference.

## Alternatives considered

- **Only `correlation_id`, drop causation/command** — rejected: cannot
  reconstruct cause-trees, cannot answer "what caused this side
  effect."
- **Carry the triad on the command but not the event** — rejected:
  events outlive commands; replay must reconstruct chains from
  metadata alone.
