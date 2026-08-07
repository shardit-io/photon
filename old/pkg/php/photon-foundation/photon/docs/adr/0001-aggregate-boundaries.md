# ADR 0001 — Aggregate boundaries

- Status: Accepted
- Date: 2026-05-03
- Initiative: Photon versioned-state v1
- Source of truth: [versioned-state.md](../../../../../../ws/apps/photon/todo/versioned-state.md) (design doc)
- Target package: `init/photon` (PHP) — `/home/user/rx/pkg/php/photon-foundation/photon`

## Context

Photon's event-sourced model needs explicit aggregate boundaries before
the first event lands in `photon_events`. Boundaries determine:

- which invariants are protected by a single optimistic-concurrency check,
- which streams of events replay together,
- where snapshots and projections branch,
- which entities collaborate via sagas instead of direct mutation.

Photon spans both a CMS surface (Profile / Page / Site / Document) and
commerce (Cart / Order). CRDT-style co-editing on document bodies must not
fight optimistic concurrency on document metadata.

## Decision

The following aggregates are recognized in v1:

| Aggregate          | Stream key (aggregate_id)       | Purpose / invariants                                                                 |
| ------------------ | ------------------------------- | ------------------------------------------------------------------------------------ |
| **Profile**        | `profile_id` (UUID v7)          | Workspace-level identity; owns branches, releases, members.                          |
| **Site**           | `site_id` (UUID v7)             | Per-profile site definition: locales, settings, asset metadata.                      |
| **Page**           | `page_id` (UUID v7)             | Routing + lifecycle for a single page (created/published/archived).                  |
| **Document**       | `document_id` (UUID v7)         | Document metadata, status, locking. **Does not** carry rich body.                    |
| **DocumentBody**   | `document_body_id` (UUID v7)    | CRDT-able rich content of a Document. Separate stream, separate version counter.     |
| **Cart**           | `cart_id` (UUID v7)             | Shopping cart lifecycle; merges with Order on checkout.                              |
| **Order**          | `order_id` (UUID v7)            | Commerce order with payment + fulfilment invariants.                                 |

Rules:

- **One aggregate = one stream = one optimistic-concurrency boundary.**
- **Document and DocumentBody are split.** Metadata edits and body edits
  do not contend. DocumentBody uses its own version counter (see
  ADR 0008).
- Cross-aggregate consistency is **eventual** — coordinated by Temporal
  sagas (ADR 0004), not synchronous transactions.
- Cross-aggregate reads default to JOIN-first (ADR 0011).
- Profile DAG legacy data is migrated as `*Imported` events; see
  ADR 0010.

## Consequences

- Two streams per editable document; UIs that show "version" must pick
  one (typically Document for status, DocumentBody for content).
- Sagas, not transactions, enforce checkout (Cart→Order) and publication
  (Page/Document → Site projection).
- Adding a new aggregate is a deliberate ADR-level decision, not a
  refactor.

## Alternatives considered

- **Single Document aggregate including body** — rejected: CRDT body
  updates would burn version numbers and produce false
  ConcurrencyException on metadata forms.
- **Site as the only top-level aggregate** — rejected: too coarse,
  every concurrent edit would contend.
