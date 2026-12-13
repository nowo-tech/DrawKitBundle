# Feature Specification: DrawKitBundle baseline

**Feature Branch**: `001-baseline`
**Created**: 2026-12-13
**Status**: Baseline of release 0.1.0 (operations, storage, access, console; no controllers)
**Input**: Design contract [`docs/CONTRACT.md`](../../docs/CONTRACT.md) v0.1 (owner decisions and 0.1.0 deviations in
§17–§18) and the 0.1.0 source tree.

Related: [`docs/SPEC-DRIVEN-DEVELOPMENT.md`](../../docs/SPEC-DRIVEN-DEVELOPMENT.md),
[`docs/CONFIGURATION.md`](../../docs/CONFIGURATION.md), [`docs/USAGE.md`](../../docs/USAGE.md),
[`docs/ARCHITECTURE.md`](../../docs/ARCHITECTURE.md), [`docs/SECURITY.md`](../../docs/SECURITY.md),
[`code-inventory.md`](code-inventory.md).

## Summary

DrawKitBundle runs private gift-exchange draws for a Symfony application: participants are opaque host refs in a host
scope, optional exclusions, a feasibility check, a sample uniform over every valid assignment (`random_int()`,
rejection then exact DP), versioned storage with confirmed redo, reveal own only, deny-by-default access, events and
audit without pairs, and GDPR operations. The configuration root is `nowo_draw_kit` (strict). Main surfaces:
`Nowo\DrawKitBundle\Application\DrawOperationsInterface`, the ports in `Domain\Port`, the voter attributes `DRAW_*`,
the console commands `nowo:draw-kit:{status,forget-participant,purge}` and the tables `<prefix>draw`,
`<prefix>draw_version`, `<prefix>draw_assignment` (DBAL writes, read-only mapping).

## User scenarios

### US-01 — Draw (Priority: P1)

- **Given** 5 participants and no exclusions, **when** the organizer runs the draw, **then** version 1 is stored with
  5 assignments, each participant gives once and receives once, nobody gives to themself.
- **Given** exclusions that leave no valid assignment, **when** the draw runs, **then** it fails with `DRAW_003` and
  nothing is stored.
- **Given** a small group, **when** many draws run, **then** every valid assignment appears with the same frequency
  (chi-square), in both modes and through the exact sampler.

### US-02 — Reveal own (Priority: P1)

- **Given** a drawn version, **when** a participant reveals, **then** they get their own recipient only, `firstReveal`
  the first time; a non-participant gets `DRAW_007`; a stranger without access gets `ACCESS_002`.
- **Given** a redo, **when** a participant reveals, **then** they get the new version's recipient; the superseded one
  can never be revealed again.

### US-03 — Redo on purpose (Priority: P1)

- **Given** a drawn version, **when** the organizer runs without confirmation, **then** `DRAW_005`; with a stale
  expected version, `DRAW_006`; with both, a new version supersedes the old one.
- **Given** the same idempotency key and input, **when** a run is retried, **then** the stored result is returned.

### US-04 — Access and privacy (Priority: P1)

- **Given** the defaults, **when** anyone calls an operation, **then** it is denied; a checker or a listener grants;
  a deny sticks.
- **Given** `organizer_can_view_all: false`, **when** an organizer asks for every pair, **then** it is denied.
- **Given** any operation, **when** events, audit and logs are inspected, **then** no pair appears.

### US-05 — GDPR (Priority: P2)

- **Given** a participant in a draw, **when** they are forgotten, **then** their ref is replaced in every version by
  one placeholder per draw and the draw stays valid.
- **Given** superseded versions older than the retention, **when** purge runs, **then** they are deleted.

### US-06 — Worker mode and contention (Priority: P2)

- **Given** one kernel serving many requests, **when** grants change between requests, **then** no grant leaks and
  memory stays flat.
- **Given** two connections redoing from the same version, **when** they race, **then** one wins and the other gets
  `DRAW_006`; two creations of the scope's draw end with one draw.

## Functional requirements

### Bundle and DI

- **FR-BUNDLE-001**: Strict configuration tree with the defaults of the contract (§14, deviations §18).
- **FR-BUNDLE-002**: Services for a standard host and ports for a DDD host; random source only in the test
  environment; AuditKit sink when the recorder exists.

### Domain

- **FR-DOMAIN-001**: Value objects validate every input and compare byte for byte (REQ-SEC-006).
- **FR-DOMAIN-002**: Draw, version, assignment, request, result, status snapshots without pairs except
  `RevealedAssignment` / `DrawAssignmentList`.
- **FR-DOMAIN-003**: Typed errors `DRAW_000`…`DRAW_008`, `ACCESS_001` / `002` with static translated messages.

### Algorithm

- **FR-ALGO-001**: Feasibility by perfect matching before any random draw.
- **FR-ALGO-002**: Rejection sampling with `random_int()` in canonical order, bounded attempts, exact samplers under
  the caps, `DRAW_004` above; uniform over valid assignments.
- **FR-ALGO-003**: Post-condition verifier before any write.

### Operations

- **FR-OPS-001**: `configure` creates or updates the scope's draw (one per scope by default).
- **FR-OPS-002**: `run` with expected version, confirmation and idempotency, under the draw's row lock.
- **FR-OPS-003**: `revealOwn`, `status`, `viewAll` (opt-in, audited).
- **FR-OPS-004**: `forgetParticipant`, `forgetScope`, `exportParticipantData`, `purge`.

### Storage and concurrency

- **FR-STORAGE-001**: Three tables, DBAL writes in write units, read-only mapping, exact collations, configurable prefix.
- **FR-CONC-001**: Row lock, unique keys, replays, savepoints (REQ-RUNTIME-003).

### Access, events, audit, console

- **FR-ACCESS-001**: Deny by default; checker, event, voter, guard.
- **FR-EVENT-001**: Events after commit without pairs; audit sinks (PSR-3, AuditKit).
- **FR-CONSOLE-001**: `status`, `forget-participant`, `purge`.
- **FR-I18N-001**: Ten locales of the error messages.
- **FR-TESTING-001**: `SeededRandomSource` for host tests.

## Success criteria

- **SC-001**: 100 % line coverage of `src/`; PHPStan max; Deptrac without violation; Igor without finding.
- **SC-002**: Chi-square uniformity tests green.
- **SC-003**: Database suite green on SQLite, MySQL 8.4, MySQL 9.x, MariaDB 11.4 and PostgreSQL 17.

## Non-goals

Group management, wish lists, notifications, money handling, controllers or a public API in 0.1 (Twig reveal
component in 0.2).
