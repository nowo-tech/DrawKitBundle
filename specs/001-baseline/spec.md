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
  (chi-square), in both modes and through the exact sampler; **and** enumerating every branch of the random source
  gives each valid assignment exactly the same probability (`1/count`).
- **Given** exclusions that leave a participant one possible recipient or giver (n ≥ 3), **when** the draw runs,
  **then** it fails with `DRAW_009` and nothing is stored.
- **Given** exclusions that still force a pair through the structure, **when** the draw runs, **then** the version is
  stored with `inferable: true`, and `status()` and a replay return it.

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
- **Given** a logged-in user, **when** an operation is called with another actor, **then** it is denied.

### US-05 — GDPR (Priority: P2)

- **Given** a participant in a draw, **when** they are forgotten, **then** their ref is replaced in every version by
  one placeholder per draw and the draw stays valid.
- **Given** an organizer who is not a participant, **when** their actor ref is forgotten, **then** `created_by` and
  `drawn_by` hold a placeholder in every draw, and the export of that person lists no organized draw any more.
- **Given** a forgotten participant, **when** the stored digests are inspected, **then** none is derived from their ref.
- **Given** superseded versions older than the retention, **when** purge runs, **then** they are deleted.

### US-06 — Worker mode and contention (Priority: P2)

- **Given** one kernel serving many requests, **when** grants change between requests, **then** no grant leaks and
  memory stays flat.
- **Given** two connections redoing from the same version, **when** they race, **then** one wins and the other gets
  `DRAW_006`; two creations of the scope's draw end with one draw.
- **Given** two processes with the same idempotency key, a reveal during a redo, or a run chosen as deadlock victim,
  **when** they race through the production write runner, **then** one draw is stored, the reveal sees the new version,
  and the victim is replayed.
- **Given** a host transaction around a run on the same connection, **when** the host rolls back, **then** no event or
  audit record is emitted; **when** it commits, **then** they run afterwards at nesting level 0, never inside the
  commit.

## Functional requirements

### Bundle and DI

- **FR-BUNDLE-001**: Strict configuration tree with the defaults of the contract (§14, deviations §18).
- **FR-BUNDLE-002**: Services for a standard host and ports for a DDD host; random source only in the test
  environment; AuditKit sink when the recorder exists.

### Domain

- **FR-DOMAIN-001**: Value objects validate every input and compare byte for byte (REQ-SEC-006).
- **FR-DOMAIN-002**: Draw, version, assignment, request, result, status snapshots without pairs except
  `RevealedAssignment` / `DrawAssignmentList`.
- **FR-DOMAIN-003**: Typed errors `DRAW_000`…`DRAW_009`, `ACCESS_001` / `002` with static translated messages.

### Algorithm

- **FR-ALGO-001**: Feasibility by perfect matching before any random draw.
- **FR-ALGO-002**: Rejection sampling with `random_int()` in canonical order, bounded attempts, exact samplers under
  the caps, `DRAW_004` above; uniform over valid assignments.
- **FR-ALGO-003**: Post-condition verifier before any write.
- **FR-ALGO-004**: At least two possible recipients and givers per participant when n ≥ 3 (`DRAW_009`); forced-pair
  detection (Dulmage-Mendelsohn in derangement mode, exact counting in single-cycle mode up to the cap) sets
  `inferable`, stored on the version.

### Operations

- **FR-OPS-001**: `configure` creates or updates the scope's draw (one per scope by default).
- **FR-OPS-002**: `run` with expected version, confirmation and idempotency, under the draw's row lock.
- **FR-OPS-003**: `revealOwn`, `status`, `viewAll` (opt-in, audited).
- **FR-OPS-004**: `forgetParticipant`, `forgetActor`, `forgetScope`, `exportParticipantData` (own assignments and
  organized draws), `purge`.

### Storage and concurrency

- **FR-STORAGE-001**: Three tables, DBAL writes in write units, read-only mapping, exact collations, configurable prefix.
- **FR-STORAGE-002**: Participants and exclusions digests are HMAC-SHA-256 keyed from `kernel.secret`, used only for
  idempotent replays; rows found by ref, scope or key are re-checked byte for byte in PHP.
- **FR-CONC-001**: Row lock, unique keys, replays, savepoints (REQ-RUNTIME-003).
- **FR-CONC-002**: Events and audit after the host's outermost commit: a DBAL middleware marks committed work, the next
  bundle write or a request / console / Messenger boundary runs it at nesting level 0; a rollback drops it.

### Access, events, audit, console

- **FR-ACCESS-001**: Deny by default; checker, event, voter, guard.
- **FR-ACCESS-002**: With a user in the token, the actor passed must be the checker's `actorFor(user)`.
- **FR-EVENT-001**: Events after commit without pairs; audit sinks (PSR-3, AuditKit).
- **FR-CONSOLE-001**: `status`, `forget-participant` (with `--actor`), `purge`.
- **FR-I18N-001**: Ten locales of the error messages.
- **FR-TESTING-001**: `SeededRandomSource` for host tests.

## Success criteria

- **SC-001**: 100 % line coverage of `src/`; PHPStan max; Deptrac without violation or uncovered class; Igor without
  finding.
- **SC-002**: Uniformity: chi-square tests green and the exhaustive branch enumeration exact (`1/count`).
- **SC-003**: Database suite green on SQLite, MySQL 8.4, MySQL 9.x, MariaDB 11.4 and PostgreSQL 17, and on DBAL 3.
- **SC-004**: [`code-inventory.md`](code-inventory.md) maps **117 / 117** production files under `src/` (104 PHP, 3
  Doctrine XML mappings, 10 translation catalogues); `find src -type f | wc -l` gives the same count.

## Key entities

- **Draw**: one per scope by default (`scope_kind`, `scope_id`, `scope_slot`); mode, budget, exchange date, current
  version, row version, creator. The row every write locks.
- **DrawVersion**: number, participant count, participants / exclusions digests (HMAC), mode, algorithm, attempts,
  `inferable`, status (current / superseded), who drew it and when, idempotency key.
- **Assignment**: giver → stored recipient (plain or sealed by the host cipher) per version, `revealed_at`.
- **ParticipantRef / ActorRef / DrawScope / DrawId / IdempotencyKey**: validated exact identifiers of the host.

## Assumptions

- The host authenticates users and maps them to actors and participants (checker, directory).
- The host decides who may set exclusions (an organizer trust boundary) and keeps the exclusion list if it needs it.
- The bundle's tables live on one Doctrine connection; the host may wrap calls in its own transaction there.

## Validation commands

```bash
make test-coverage-100      # 100 % of src/
make test-with-db           # Database suite on MySQL / MariaDB / PostgreSQL
make phpstan && composer deptrac && make igor
make validate-phpdoc && make validate-translations
make release-check          # everything above, plus the demo
```

## Non-goals

Group management, wish lists, notifications, money handling, controllers or a public API in 0.1 (Twig reveal
component in 0.2).
