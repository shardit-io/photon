# ADR 0004 — Temporal.io as the only saga / workflow orchestrator

- Status: Accepted (binding; no in-process saga managers permitted in v1)
- Date: 2026-05-03
- Initiative: Photon versioned-state v1
- Source of truth: [versioned-state.md](../../../../../../ws/apps/photon/todo/versioned-state.md) (design doc)

## Context

Sagas, process managers, scheduled flows, two-phase uploads, retries,
compensations, and timed releases all need durable orchestration.
Photon's design doc (versioned-state §1.4) commits to Temporal.io with
100% confidence; this ADR records that commitment as a binding
constraint and lists the consequences for the foundation.

## Decision

**Temporal.io is the single orchestrator for every saga, process
manager, and scheduled workflow in Photon.**

- Temporal cluster is provisioned in Phase 2 (self-hosted via Docker
  compose in dev; self-hosted or Temporal Cloud in production).
- PHP integration via the official **PHP SDK over Roadrunner**.
- Workflows are PHP classes/methods using native async/await
  semantics. Activities call into Photon command handlers and
  third-party services.
- Retries, timers, signals, and compensation are expressed natively in
  Temporal — Photon does not reinvent them.
- **In-process saga managers are forbidden** in v1. Anything that
  resembles "background runner reading from event log and emitting
  follow-up commands" must be a Temporal workflow.
- Scheduled releases use **Temporal timers**, not Laravel scheduler.
- Two-phase blob uploads (ADR 0006) run as Temporal workflows.

## Correlation propagation contract

- Every command carries `correlation_id`, `command_id`,
  `parent_event_id` in its metadata (ADR 0007).
- Workflows that handle commands inherit `correlation_id` into
  `WorkflowContext` and propagate it to all child activities and
  spawned commands.
- Search attributes `correlation_id` and `command_id` are set on
  every workflow so it can be located via Temporal Web UI.

## Replay safety

- Activities are idempotent. Workflows pass `assertNoSideEffectsDuringReplay`
  in the test suite (Temporal test framework).
- Side-effect tracking is mandatory before blue-green projection
  rebuild (Phase 11) — replay during rebuild MUST NOT re-fire
  external effects (emails, payments, webhooks).

## Consequences

- Operational dependency on Temporal cluster from Phase 2 onward.
- All durable retries / compensations live in workflows, not in code
  scattered across queue jobs.
- Local dev cost: docker compose runs Temporal alongside Postgres.

## Alternatives considered

- **Laravel queues + custom retry policies** — rejected: no
  compensation, no signals, no time-travel testing.
- **Mixed: simple cases in queues, complex in Temporal** — rejected:
  drift between approaches across phases is exactly the cost this
  decision avoids.
