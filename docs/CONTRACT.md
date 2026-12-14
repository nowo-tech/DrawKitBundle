# Draw kit bundle (DrawKitBundle). Contract v0.1

Status 2026-12-13: **v0.1 accepted.** The owner accepted every recommended answer of Q-DK-1…11 (section 17); 0.1.0 is
built on `feat/0.1.0` with the deviations of section 18.

## Table of contents

- [Summary (10 lines)](#summary-10-lines)
- [Sources read for this contract](#sources-read-for-this-contract)
- [0. Findings that shaped the contract](#0-findings-that-shaped-the-contract)
- [1. Purpose and non-goals](#1-purpose-and-non-goals)
- [2. Package](#2-package)
- [3. Shape](#3-shape)
- [4. Layout and architecture (REQ-ARCH-001 / 002)](#4-layout-and-architecture-req-arch-001--002)
- [5. Domain model (all `final readonly`, validated in the constructor)](#5-domain-model-all-final-readonly-validated-in-the-constructor)
  - [5.1 Identifiers (REQ-SEC-006: exact bytes, no trimming, no folding)](#51-identifiers-req-sec-006-exact-bytes-no-trimming-no-folding)
  - [5.2 Aggregates](#52-aggregates)
  - [5.3 Enums and codes](#53-enums-and-codes)
- [6. Algorithm](#6-algorithm)
  - [6.1 Random source](#61-random-source)
  - [6.2 Feasibility (before any random draw)](#62-feasibility-before-any-random-draw)
  - [6.3 Sampling](#63-sampling)
  - [6.4 Post-conditions (asserted before persisting, and by property tests)](#64-post-conditions-asserted-before-persisting-and-by-property-tests)
- [7. Application operations (`DrawOperationsInterface`)](#7-application-operations-drawoperationsinterface)
- [8. Persistence, versioning and concurrency (REQ-RUNTIME-003)](#8-persistence-versioning-and-concurrency-req-runtime-003)
  - [8.1 Tables (DBAL writes in write units; read-only ORM mapping for the host's schema tool / migrations)](#81-tables-dbal-writes-in-write-units-read-only-orm-mapping-for-the-hosts-schema-tool--migrations)
  - [8.2 Run write unit](#82-run-write-unit)
- [9. Access (house pattern, REQ-UI-002)](#9-access-house-pattern-req-ui-002)
- [10. Events and audit](#10-events-and-audit)
- [11. Privacy and security model](#11-privacy-and-security-model)
- [12. GDPR](#12-gdpr)
- [13. Tests (100 % line coverage, REQ-TEST-003)](#13-tests-100--line-coverage-req-test-003)
- [14. Configuration (full tree, defaults)](#14-configuration-full-tree-defaults)
- [15. Releases](#15-releases)
- [16. First consumer app adoption notes](#16-first-consumer-app-adoption-notes)
- [17. Owner decisions (Q-DK, 2026-12-13)](#17-owner-decisions-q-dk-2026-12-13)
- [18. 0.1.0 deviations from this contract](#18-010-deviations-from-this-contract)

## Summary (10 lines)

1. Gift-exchange ("Secret Santa") draws over a group the host owns: 2 or more participants given as **opaque host
   refs**; each participant gives to exactly one recipient and receives from exactly one; nobody draws themself.
2. Optional **exclusions** (couples, same household, last year's pair), directed or symmetric; a **feasibility check**
   (perfect matching, Hall's theorem) refuses impossible configurations before any random draw.
3. The result is **uniform over all valid assignments**: Fisher–Yates with `random_int` (CSPRNG) plus rejection of
   invalid permutations, bounded attempts, and an exact fallback sampler for small, tightly constrained groups (§6).
4. Draws are **versioned**: a version is persisted whole in one transaction; a redo needs explicit confirmation and the
   expected current version, and supersedes the previous version atomically.
5. **Reveal own only**: an authenticated participant gets only their own recipient, on an explicit call, never inside a
   bulk payload; the organizer does not see other pairs by default (Q-DK-3).
6. Budget (minor units + currency) and exchange date are metadata only; the bundle never handles money.
7. Access through the house pattern: `DrawKitAccessCheckerInterface::can()` / `canForActor()`, a `DRAW_ACCESS_CHECK`
   event and a guard; deny by default for anything not mapped.
8. Events and audit carry ids, versions and counts, **never a giver/recipient pair**.
9. No HTTP API and no own front-end in 0.1: Application operations the host exposes on its own routes (a run route and
   a reveal-own route in the first consumer app); optional Twig reveal component in 0.2 (Q-DK-8).
10. House bars from the first PR: REQ-ARCH-001 / 002, REQ-RUNTIME-002 / 003, REQ-SEC-004 / 005 / 006, REQ-UI-002 / 003
    (0.2), 7 locales, PHPStan max, 100 % coverage, standard + DDD hosts; immediate security audit before 0.1.0.

## Sources read for this contract

| Source | What was read |
| --- | --- |
| First consumer app, product requirements | The gift-exchange feature: a group, an exchange date, an optional budget, two or more people, one recipient each, nobody draws themselves, each person sees only their own result, a redo needs confirmation and replaces the previous result |
| First consumer app, architecture | The gift-exchange context (draw, version, assignment), one assignment per participant and version, who may configure, redo and reveal |
| First consumer app, test plan | The draw scenario: unique recipient other than self, another person's result blocked, a redo replaces the result |
| First consumer app, API description | A run route (participants, budget, date, redo confirmation, expected version) and a reveal-own route |
| First consumer app, UI prototype | The prototype draw logic (a shuffle where each person gives to the next) and its reveal screen |
| House rules | `BUNDLES_FULL_SPECS_DETAILS.md` (REQ-ARCH-001/002, REQ-RUNTIME-002/003, REQ-UI-002/003, REQ-SEC-004/005/006, REQ-TEST-003), `BUNDLES_FIX_RULES.md`, the house agent rules, SeedKit contract (format, access pattern, `canForActor`) |

## 0. Findings that shaped the contract

| # | Finding | Effect |
|---|---|---|
| F1 | The prototype shuffles and links each person to the next: every result is **one single cycle**. Only (n−1)! of the !n derangements can come out (n = 5: 24 of 44), so it is not uniform over valid assignments, and it uses a non-cryptographic random source | Contract samples uniform derangements (§6). "Single cycle" is offered as an explicit mode, not the default (Q-DK-1). The first consumer app must not port the prototype code |
| F2 | Rejection sampling over uniform permutations is exactly uniform on the accepted set, but with exclusions the acceptance rate can be tiny (one valid assignment out of n!) | Feasibility check first; bounded attempts; exact DP sampler for n ≤ 16 when rejection runs out; else a typed "too constrained" error, nothing written (§6.3, Q-DK-2) |
| F3 | With n = 2 the result is known to both; with n = 3 the two derangements are both 3-cycles, so knowing your own recipient reveals the whole draw | Documented; `DrawResult::inferable` flag (n ≤ 3) so the host can warn the organizer; minimum stays 2 as the product requirements say (Q-DK-5) |
| F4 | The consumer's reveal answers a display name; a bundle only knows opaque refs | Reveal returns `ParticipantRef` + version; the host resolves the display name (and must not reveal more than that) |
| F5 | The consumer's API has no read of the draw's public state (version, participant count, budget, date, drawn at) and no field for exclusions | Bundle offers `status()` (no pairs) and exclusions in the run command; the first consumer app decides whether to add them (findings list in the report) |
| F6 | The consumer's run route already requires an expected version (`If-Match`) | Maps to the expected-version check of §8 (ETag = `"draw-<id>-v<n>"`) |
| F7 | Storage of pairs is plain data: anyone with database access reads the whole draw | Optional `AssignmentCipherInterface` port (Q-DK-4); default plain, documented |

## 1. Purpose and non-goals

**Purpose.** A small, auditable domain kit for private gift-exchange draws: configure, check feasibility, draw
uniformly, persist versions, reveal one's own assignment. The host owns the group, the members, the names, the
notifications and the routes.

**Non-goals (0.x):** no group / membership management; no wish lists or gift tracking; no notifications or mail (events
only); no money handling (budget is a label); no multi-round or "chain" games beyond the single-cycle mode; no public
HTTP API or MCP tools (Q-DK-8); docs never compare with other products.

## 2. Package

| Item | Proposal |
|---|---|
| Name | `DrawKitBundle`, Composer `nowo-tech/draw-kit-bundle`, GitHub `nowo-tech/DrawKitBundle` (public, MIT) |
| Namespace / class | `Nowo\DrawKitBundle` / `NowoDrawKitBundle`; config root `nowo_draw_kit`; Twig `@NowoDrawKit`; translation domain `NowoDrawKitBundle` (en, es, ca, eu, gl, fr, pt) |
| PHP / Symfony | `>=8.2 <8.7`; `^7.4 \|\| ^8.0`; demos Symfony 7.4 + 8.2 on FrankenPHP worker, MySQL |
| Runtime deps | `symfony/{framework-bundle,config,dependency-injection,http-kernel,event-dispatcher,uid,clock,console}`, `doctrine/dbal ^3.8.2 \|\| ^4.0`, `doctrine/doctrine-bundle`, `doctrine/orm` (read-only mapping of bundle tables), `nowo-tech/transaction-contract ^1.0`, `nowo-tech/transaction-doctrine ^1.8`, `nowo-tech/migrations-kit-contracts ^1.0` (exact-key columns), `psr/log`, `psr/clock` |
| Suggest | `symfony/security-bundle` (voter), `nowo-tech/audit-kit-bundle` (audit bridge), `nowo-tech/ui-kit-bundle` + `form-kit-bundle` (0.2 component), `nowo-tech/currency-kit-bundle` (currency codes / formatting of the budget) |
| First tag | 0.1.0 after S1 + immediate security audit (a privacy feature); 1.0.0 after `bundle-req-audit` 100 % + SEC-004 |

## 3. Shape

```
  Host (first consumer app, any Symfony app)
  ports: DrawScopeResolverInterface · DrawKitAccessCheckerInterface · ParticipantDirectoryInterface (optional)
         AssignmentCipherInterface (optional) · DrawAuditSinkInterface
  ────────────────────────────────────────────────────────────────────────────────────────────
  Application  DrawOperations: configure · run (first / redo) · revealOwn · status · forgetParticipant
               FeasibilityChecker · AssignmentSampler (rejection + exact DP) · RandomSource port
  Domain       Draw, DrawVersion, Assignment (plain PHP), VOs, enums, events, exceptions
  Infra        DBAL draw store (write units, FOR UPDATE), read-only ORM mapping, CSPRNG random source
  Bridges      AuditKit · Symfony Security voter · Twig reveal component (0.2)
  Console      nowo:draw-kit:{status,forget-participant,purge}
```

## 4. Layout and architecture (REQ-ARCH-001 / 002)

```
src/Domain/            Draw, DrawVersion, Assignment, VOs, enums, ports, events, exceptions   (plain PHP)
src/Application/       DrawOperations, FeasibilityChecker, AssignmentSampler, ExactSampler      (ports only)
src/Infrastructure/Dbal/        DbalDrawStore, write units, collation listener, reference DDL
src/Infrastructure/Doctrine/    read-only entities + XML mapping + attribute twins
src/Infrastructure/Random/      CsprngRandomSource (random_int)
src/Infrastructure/Symfony/     DI, config tree, voter, guard, console, Twig (0.2)
src/Bridge/AuditKit/
src/Testing/                    SeededRandomSource (tests only, Deptrac layer "Testing")
```

- Deptrac strict (`deptrac.yaml` from the house Deptrac template), `--fail-on-uncovered`; Domain has no
  Symfony / Doctrine / HTTP types (rule 3 strict, no edge exception).
- `tests/Architecture`: no `persist(`, `flush(`, `clear(`, `resetManager(` in `src/`; no `rand(`, `mt_rand(`,
  `shuffle(`, `array_rand(`, `uniqid(`, `lcg_value(` anywhere in `src/` (only `RandomSourceInterface`).
- Public surface = interfaces + VOs + events + enums; standard hosts use the bundle's services directly, DDD hosts
  depend on `DrawOperationsInterface` and the ports.

## 5. Domain model (all `final readonly`, validated in the constructor)

### 5.1 Identifiers (REQ-SEC-006: exact bytes, no trimming, no folding)

| VO | Rule |
|---|---|
| `DrawId` | UUID v7 |
| `DrawScope` | `kind` `\A[a-z][a-z0-9_]{0,31}\z` + `id` 1–128 bytes UTF-8, no control / format chars, no edge whitespace; First consumer app: `plan:<uuid>` |
| `ParticipantRef` | 1–128 bytes, same rules; compared with `===`; host decides the meaning (first consumer app: account UUID or membership UUID, QA-1 in the report) |
| `ActorRef` | same rules; `system` reserved for console |
| `Money` | `int minor` ≥ 0 ≤ 10^12 + `string currency` ISO 4217 `\A[A-Z]{3}\z` (no float) |
| `ExchangeDate` | `Y-m-d` calendar date (no time, no zone) |

### 5.2 Aggregates

| Type | Content |
|---|---|
| `Draw` | `DrawId id`, `DrawScope scope`, `?Money budget`, `?ExchangeDate date`, `DrawMode mode`, `int currentVersion` (0 = configured, never drawn), `int rowVersion` (optimistic), `createdBy`, timestamps |
| `DrawVersion` | `DrawId`, `int number` (1…), `int participantCount`, `string participantsDigest` (SHA-256 of sorted refs, for audit and idempotency), `string exclusionsDigest`, `DrawAlgorithm algorithm` (`rejection` / `exact_dp`), `int attempts`, `DrawVersionStatus status` (`current` / `superseded`), `drawnAt`, `drawnBy`, `?supersededAt` |
| `Assignment` | `DrawId`, `int version`, `ParticipantRef giver`, `ParticipantRef recipient` (or ciphertext, §11), `?revealedAt` |
| `Exclusion` | `ParticipantRef giver`, `ParticipantRef forbiddenRecipient`; `ExclusionSet::symmetric(a, b)` adds both directions |
| `DrawRequest` | `DrawId`, `list<ParticipantRef>` (2 … `limits.max_participants`, unique by bytes), `ExclusionSet`, `int expectedVersion`, `bool confirmRedraw`, `ActorRef actor`, optional `IdempotencyKey` |
| `DrawResult` | `int version`, `int participantCount`, `bool inferable` (n ≤ 3, F3), `DrawAlgorithm`, `int attempts`; **no pairs** |
| `RevealedAssignment` | `int version`, `ParticipantRef recipient`, `bool firstReveal` |
| `DrawStatus` | `version`, `participantCount`, `budget`, `date`, `drawnAt`, `bool actorIsParticipant`, `bool actorHasRevealed`; with Q-DK-6 also `revealedCount`; **no pairs** |

### 5.3 Enums and codes

`DrawMode { Derangement; SingleCycle }` (default `Derangement`, Q-DK-1), `DrawAlgorithm { Rejection; ExactDp }`,
`DrawVersionStatus { Current; Superseded }`, `DrawAction { Configure; Run; Redo; Reveal; ViewStatus; ViewAll }`
(voter attributes `DRAW_CONFIGURE`, `DRAW_RUN`, `DRAW_REDO`, `DRAW_REVEAL`, `DRAW_VIEW_STATUS`, `DRAW_VIEW_ALL`).

| Code | Exception | When | HTTP (host mapping) |
|---|---|---|---|
| `DRAW_001` | `NotEnoughParticipantsException` | fewer than 2, or above `max_participants` | 422 |
| `DRAW_002` | `InvalidParticipantsException` | duplicate refs, exclusion names a non-participant, self-exclusion | 422 |
| `DRAW_003` | `InfeasibleDrawException` | no valid assignment exists (Hall violation); message static | 422 |
| `DRAW_004` | `DrawTooConstrainedException` | feasible but attempts exhausted and n above the exact sampler cap | 422 |
| `DRAW_005` | `RedrawNotConfirmedException` | a current version exists and `confirmRedraw` is false | 409 (precondition of intent) |
| `DRAW_006` | `StaleDrawVersionException` | `expectedVersion` ≠ current | 412 (`If-Match`) |
| `DRAW_007` | `NoAssignmentException` | actor is not a giver of the current version, or nothing drawn | 404 |
| `CONFLICT_001` / `002` | transaction-doctrine | lock conflict after replays | 409 + `Retry-After` |
| `ACCESS_001` / `002` | guard | hidden / forbidden | 404 / 403 |

Messages are static translation keys; never a ref, a name or a pair in a message or log.

## 6. Algorithm

### 6.1 Random source

`RandomSourceInterface::int(int $min, int $max): int`; production `CsprngRandomSource` = `random_int()` (CSPRNG,
unbiased: PHP rejects out-of-range draws internally). Tests inject `SeededRandomSource` (Testing layer only); the
container refuses a non-CSPRNG source outside `kernel.environment = test` (compiler pass).

### 6.2 Feasibility (before any random draw)

Build the bipartite graph givers → allowed recipients (all participants minus self minus exclusions). A valid
assignment exists **iff** this graph has a perfect matching (Hall's theorem). Check with Hopcroft–Karp, O(E·√n),
n ≤ 500 ⇒ < 250 000 edges. No perfect matching ⇒ `DRAW_003` before any write. For `SingleCycle` mode a perfect
matching is necessary but not sufficient (Hamiltonian cycle): feasibility is decided by the samplers (exact DP over
subsets proves infeasibility for n ≤ 16; above, `DRAW_004`); without exclusions n ≥ 2 is always feasible.

### 6.3 Sampling

```
attempts = 0
loop while attempts < limits.max_attempts (default 10 000):
    attempts++
    p = identity(participants sorted by bytes)          # canonical input order: result does not depend on input order
    for i from n-1 down to 1: j = random.int(0, i); swap p[i], p[j]      # Fisher–Yates
    Derangement:  candidate = { sorted[k] → p[k] }
    SingleCycle:  candidate = { p[k] → p[(k+1) mod n] }
    if every pair is allowed (no self, no exclusion): return candidate (algorithm = Rejection)
if n ≤ limits.exact_max_participants (default 16): return ExactSampler(…)   (algorithm = ExactDp)
throw DRAW_004
```

**Uniformity (rejection).** Fisher–Yates with an unbiased source yields each of the n! permutations with probability
1/n!. The map permutation → candidate is a bijection onto all permutations (Derangement) or n-to-1 onto the (n−1)!
cyclic permutations (SingleCycle: the n rotations of one order give the same cycle). Conditioning a uniform
distribution on the event "candidate valid" gives the uniform distribution on the valid set; attempts are independent,
so the accepted candidate is uniform on valid assignments whatever the number of attempts. Stopping after a bound
does not bias the accepted results; it only adds the failure branch, which then uses an exact sampler that is itself
uniform, so the overall output is uniform over valid assignments.

**Expected attempts.** Derangement without exclusions: acceptance = !n / n! → 1/e ≈ 0.368; the worst case is n = 3
(1/3). P(no success in 10 000 attempts) ≤ (2/3)^10000 ≈ 10^-1761. With one symmetric exclusion per person (couples)
acceptance ≈ e^-2 ≈ 0.135 for large n. Tight configurations (few valid assignments) fall to the exact sampler.
Cost per attempt O(n); 10 000 × 500 = 5·10^6 operations worst case, bounded by `limits.max_participants`.

**Exact sampler (Derangement mode).** Givers in canonical order g₀…g₍ₙ₋₁₎; `C[mask]` = number of ways to complete an
assignment for givers popcount(mask)…n−1 when `mask` is the set of recipients already used (DP over subsets, O(2ⁿ·n),
n ≤ 16 ⇒ ≤ 1.05·10^6 steps, 65 536 integers). `C[0]` = number of valid assignments (≤ 16! < 2^63). Sequential draw:
for giver k choose recipient r among allowed unused with probability `C[mask ∪ r] / C[mask]` via
`random.int(0, C[mask]−1)`; this gives each valid assignment probability exactly 1 / C[0]. `C[0] = 0` ⇒ `DRAW_003`.
SingleCycle exact sampling uses the analogous Hamiltonian-cycle DP (O(2ⁿ·n²), cap 14).

### 6.4 Post-conditions (asserted before persisting, and by property tests)

Bijection (each participant exactly once as giver and once as recipient), no self pair, no excluded pair,
SingleCycle forms one cycle. A violation is a bug: `LogicException`, nothing written.

## 7. Application operations (`DrawOperationsInterface`)

| Operation | Access | Behaviour |
|---|---|---|
| `configure(DrawScope, ?Money, ?ExchangeDate, DrawMode, ActorRef)` | `DRAW_CONFIGURE` | Creates the draw (one per scope by default, Q-DK-7) or updates metadata; metadata changes do not create a version |
| `run(DrawRequest)` | `DRAW_RUN` (first) / `DRAW_REDO` (when a version exists) | Validates, checks feasibility, samples **outside** any transaction, then persists in one write unit (§8); returns `DrawResult` |
| `revealOwn(DrawId, ActorRef)` | `DRAW_REVEAL` + actor is giver of the current version | Returns `RevealedAssignment`; sets `revealed_at` once (conditional update); never returns anything else |
| `status(DrawId, ActorRef)` | `DRAW_VIEW_STATUS` | `DrawStatus`, no pairs |
| `viewAll(DrawId, ActorRef)` | `DRAW_VIEW_ALL` (off unless Q-DK-3 enables it) | Full list for an organizer when the host allows it; audited every time |
| `forgetParticipant(ParticipantRef)` | console / host eraser | §12 |

Reveal is a separate call by design: the host must expose it on its own route (first consumer app: `GET …/draw/me`) answered
with `Cache-Control: no-store, private` and never embed it in the plan payload. The 0.2 Twig component renders a
"Reveal" button that fetches it on click (no pair in the initial HTML).

## 8. Persistence, versioning and concurrency (REQ-RUNTIME-003)

### 8.1 Tables (DBAL writes in write units; read-only ORM mapping for the host's schema tool / migrations)

| Table | Columns / constraints |
|---|---|
| `nowo_draw` | `id` UUID PK; `scope_kind`, `scope_id` (binary NO PAD); `mode`; `budget_minor`, `budget_currency` nullable; `exchange_date` nullable; `current_version` int; `row_version` int; `created_by`; `created_at`, `updated_at`; unique `(scope_kind, scope_id)` when `one_per_scope` |
| `nowo_draw_version` | PK `(draw_id, number)`; `participant_count`; `participants_digest`; `exclusions_digest`; `algorithm`; `attempts`; `status`; `drawn_by`; `drawn_at`; `superseded_at`; `idempotency_key` nullable, unique `(draw_id, idempotency_key)` |
| `nowo_draw_assignment` | PK `(draw_id, version, giver_ref)`; unique `(draw_id, version, recipient_ref)`; `CHECK (giver_ref <> recipient_ref)` when not encrypted; `revealed_at` nullable; refs binary NO PAD |

The two unique keys make "one assignment per participant and version" (first consumer app architecture) and "unique recipient"
database invariants; the CHECK backs "no self". Exclusions are not stored (only their digest), Q-DK-9.

### 8.2 Run write unit

1. Outside the unit: validate, feasibility, sample (pure CPU, no lock held).
2. Unit (transaction-contract runner, configured connection): `SELECT … FROM nowo_draw WHERE id = ? FOR UPDATE`;
   `current_version ≠ expectedVersion` ⇒ `DRAW_006`; current > 0 and not `confirmRedraw` ⇒ `DRAW_005`;
   `UPDATE nowo_draw_version SET status = superseded, superseded_at = now WHERE draw_id = ? AND status = current`;
   insert version n+1 and its n assignments (multi-row insert, ≤ 500 per statement);
   `UPDATE nowo_draw SET current_version = n+1, row_version = row_version + 1`.
3. After commit: `DrawPerformedEvent` / `DrawRedoneEvent`, audit.

- Superseded versions keep their rows (history) until `retention.superseded_days` (default 30, Q-DK-9), purged by
  `nowo:draw-kit:purge` in keyset batches; reveal always reads the **current** version only, so a superseded result
  can never be revealed again ("rehacer invalida").
- Replays: lock conflict ⇒ replay ×3 with `ResetBetweenAttemptsInterface` (the sample is re-used; the version check
  re-runs), then `CONFLICT_001`. An idempotency key makes a retried HTTP call return the same `DrawResult`.
- Two organizers redoing at once: the second sees `expectedVersion` stale ⇒ `DRAW_006` (412 with `If-Match`).
- Never touches the host EntityManager; host transaction open ⇒ savepoint (PostgreSQL rollback-to-savepoint).
- Worker mode (REQ-RUNTIME-002): services stateless; no memo of draws, refs or reveals across requests.
- `docs/CONCURRENCY.md`; real-database CI job (MySQL 8.4 + 9.x, MariaDB 11.4, PostgreSQL 17; DBAL 3 / 4) required.

## 9. Access (house pattern, REQ-UI-002)

```yaml
nowo_draw_kit:
    security:
        access_checker: null            # service implementing DrawKitAccessCheckerInterface (required in production)
        allow_unauthenticated: false
        organizer_can_view_all: false   # Q-DK-3; true only enables DRAW_VIEW_ALL for the checker to grant
```

- `DrawKitAccessCheckerInterface { can(?object $user, DrawAction, DrawSubject): bool; canForActor(ActorRef, DrawAction,
  DrawSubject): bool; actorFor(?object $user): ?ActorRef }`; `DrawSubject` = `DrawId` + `DrawScope`.
- Default checker: **deny everything** (a draw has no meaningful role default; Q-DK-10); `AllowAll` only with
  `allow_unauthenticated` for the demo. `DRAW_REVEAL` additionally requires actor = giver in the current version,
  checked by the bundle after the host grants it (the host cannot widen it). `DRAW_VIEW_ALL` is never granted unless
  `organizer_can_view_all: true`.
- `DrawAccessCheckEvent` (action, subject, actor) can `grant()` / `deny()`; `DrawKitVoter` exposes the attributes.
- Console has no token: `canForActor(system, …)` + event with channel console; only status / forget / purge.
- First consumer app mapping: organizer ⇒ configure / run / redo / view status; member ⇒ view status / reveal; guest ⇒ nothing.
  Non-participant asking `revealOwn` ⇒ `DRAW_007` 404 (do not tell "you are not in the draw" apart from "no draw").

## 10. Events and audit

Events (after commit; ids, versions, counts only): `DrawConfiguredEvent`, `DrawPerformedEvent` (draw, version,
participantCount, algorithm, actor), `DrawRedoneEvent` (+ superseded version), `AssignmentRevealedEvent` (draw,
version, **giver** ref only, first reveal flag), `DrawParticipantForgottenEvent`. Hosts send "the draw is ready"
notifications from `DrawPerformedEvent` without content about recipients.

Audit (`DrawAuditSinkInterface`, PSR-3 default, AuditKit bridge auto): configure, run, redo (with superseded version),
view-all (always), forget, purge. Reveals are logged at `info` only (Q-DK-6). Audit context never holds a recipient,
a pair, a name or the exclusion list (only digests and counts).

## 11. Privacy and security model

| Threat | Control |
|---|---|
| Member reads someone else's result | Reveal keyed by the authenticated actor, never by a parameter; current version only; 404 for non-givers; isolation test (five members) |
| Result leaks in a bulk payload / cache | No pair in `status()`, events, audit, logs, plan payload; `no-store` documented; Twig component fetches on click |
| Organizer peeks | `DRAW_VIEW_ALL` off by default; when on, every view audited (Q-DK-3) |
| Biased or predictable draw | CSPRNG only, architecture test bans other sources, canonical order, uniformity tests (§13) |
| Organizer re-rolls until a wanted pair | Redo needs confirmation, invalidates, audited with count; organizer cannot see pairs by default so has nothing to aim at |
| Stale / double redo | `expectedVersion` + `FOR UPDATE` + idempotency key |
| DB reader sees pairs | Optional `AssignmentCipherInterface` (encrypt recipient per row with AAD `draw|version|giver`); Q-DK-4 |
| Small-group inference (F3) | `inferable` flag, host warning text, documented limit |
| Look-alike refs | Exact binary columns, `===` checks (REQ-SEC-006) |
| DoS | `max_participants` (default 500), `max_exclusions` (default 4 × n), `max_attempts`, exact sampler caps |
| CSRF | Bundle ships no controllers in 0.1; 0.2 component POSTs carry CSRF (REQ-SEC-005); hosts' own routes must apply it |

## 12. GDPR

- Personal data: participant refs (pseudonymous host ids) and the link giver → recipient.
- Export (`PersonalDataExportProviderInterface` bridge for UserKit-style hosts, or a plain port): the subject's own
  current assignment as **giver** (recipient ref, version, revealed at) and the draws they are in; never who gives to
  them (that is the other participant's data).
- Erasure `forgetParticipant(ref)`: replaces the ref in every version with a per-draw tombstone
  `erased:<uuid>` (same tombstone in giver and recipient columns of one draw, so the bijection stays checkable);
  the giver who drew that person reveals "an erased participant" (host text). Host may instead redo (Q-DK-11).
- Superseded versions purged after retention; draws of deleted scopes removed by `forgetScope(DrawScope)`.

## 13. Tests (100 % line coverage, REQ-TEST-003)

- Property tests (seeded source, many seeds, n = 2…40, random exclusion sets): bijection, no self, no exclusion,
  single cycle in that mode; infeasible inputs always `DRAW_003`.
- Uniformity: n = 4 has 9 derangements: 90 000 draws, chi-square at α = 0.001 against uniform; n = 5 couples
  (exact count via DP) same test; exact sampler alone tested the same way; SingleCycle n = 5 (24 cycles).
- Feasibility: Hall-violation fixtures (one person excluded from everyone, two people allowed only one recipient).
- Isolation scenario: five members, run, each reveals own (unique, ≠ self), foreign reveal ⇒ 404, redo with confirmation
  ⇒ new version, old reveal impossible, redo without confirmation ⇒ `DRAW_005`, stale ⇒ `DRAW_006`.
- Concurrency: two connections redoing (one wins, one `DRAW_006`), reveal racing redo, replay after deadlock.
- Worker mode: two requests in one kernel, different actors, no leak. Standard host + DDD host test kernels.
- Architecture: Deptrac, banned random functions, no EM flush/clear.

## 14. Configuration (full tree, defaults)

```yaml
nowo_draw_kit:
    connection: default
    table_prefix: nowo_draw_
    one_per_scope: true
    default_mode: derangement          # derangement | single_cycle
    limits: { min_participants: 2, max_participants: 500, max_exclusions_per_participant: 4,
              max_attempts: 10000, exact_max_participants: 16, exact_cycle_max_participants: 14 }
    retention: { superseded_days: 30 }
    security: { access_checker: null, allow_unauthenticated: false, organizer_can_view_all: false }
    cipher: null                       # service implementing AssignmentCipherInterface
    audit: { auditkit: true, log_reveals: true }
```

Runtime settings (REQ-RUNTIME-004): none switchable at runtime in 0.1 (all structural); `organizer_can_view_all`
could become a provider-backed setting later if a host needs it per group.

## 15. Releases

| Version | Scope | Audit |
|---|---|---|
| 0.1.0 | Domain, samplers, DBAL store, operations, access pattern, events, audit bridge, console, GDPR ports, demo (Symfony 7.4 + 8.2, FrankenPHP worker) | Immediate security audit before the tag |
| 0.2.0 | Twig reveal component (UiKit + FormKit, CSRF, on-click fetch), optional cipher bridge (DoctrineEncrypt or Vault) | Batch audit |
| 1.0.0 | `bundle-req-audit` 100 % + SEC-004 | — |

## 16. First consumer app adoption notes

- Map the run route to `configure` + `run` (`If-Match` → `expectedVersion`, redo confirmation → `confirmRedraw`,
  members → participant refs, budget → `Money`, date → `ExchangeDate`); map the reveal route to `revealOwn`, resolving
  the display name host-side, answered `no-store`.
- Replace the prototype draw logic in any real client; never draw in the browser.
- Decide whether to add exclusions and a status read to the API (F5).

## 17. Owner decisions (Q-DK, 2026-12-13)

| # | Decision |
|---|---|
| Q-DK-1 | Default `derangement` (uniform over every valid assignment), opt-in `single_cycle` |
| Q-DK-2 | Feasibility check first; up to 10 000 rejection attempts; exact sampler up to 16 people (14 in single-cycle mode); above, `DRAW_004`, nothing saved |
| Q-DK-3 | Organizer cannot see pairs by default; `organizer_can_view_all` opt-in, every view audited |
| Q-DK-4 | `AssignmentCipherInterface` port in 0.1; cipher bridge in 0.2 |
| Q-DK-5 | Allowed from 2 people; `inferable` flag |
| Q-DK-6 | `revealed_at` per assignment; organizer sees a count; reveals logged at info, not audited |
| Q-DK-7 | One draw per scope by default (`one_per_scope`) |
| Q-DK-8 | 0.1: Application operations only, no controllers; 0.2: Twig reveal component |
| Q-DK-9 | Superseded versions kept 30 days then purged; exclusions stored only as a digest |
| Q-DK-10 | Deny everything by default |
| Q-DK-11 | Erased participant replaced by a per-draw placeholder; the draw stays valid |

## 18. 0.1.0 deviations from this contract

| Contract | 0.1.0 | Why |
|---|---|---|
| §14 `connection` + `table_prefix: nowo_draw_` | `doctrine.entity_manager` (the entity manager's connection) + `doctrine.table_prefix: nowo_`; tables are still `nowo_draw`, `nowo_draw_version`, `nowo_draw_assignment` | House pattern of the recent bundles: the read-only mapping is prepended on that entity manager so schema tools and migrations see the tables on the right connection; the table names are unchanged |
| §8.1 unique `(scope_kind, scope_id)` when `one_per_scope` | Unique `(scope_kind, scope_id, scope_slot)`; `scope_slot` is `''` with `one_per_scope`, the draw id otherwise | A conditional unique key is not portable across MySQL, MariaDB, PostgreSQL and SQLite; the extra column gives the same guarantee and lets `one_per_scope` be switched without a schema change |
| §8.1 `CHECK (giver_ref <> recipient_ref)` | No database CHECK; enforced by the verifier before every write | The ORM mapping cannot declare a portable CHECK, and with a cipher the stored recipient is ciphertext |
| §8.1 version PK `(draw_id, number)` | Same, plus index `(status, superseded_at)` for the purge | Keyset purge without a table scan |
| §8.2 multi-row insert ≤ 500 rows | 150 rows per statement | Stays far below placeholder limits on every platform (4 placeholders per row) |
| §8.2 replays with `ResetBetweenAttemptsInterface` | transaction-doctrine write unit replays (`transaction.max_replays`, default 3); the sample is computed before the unit and re-used | Same behaviour through the house write-unit API |
| §2 runtime dep `nowo-tech/migrations-kit-contracts` | Not required directly | The binary NO PAD collations are applied by the bundle's own `SchemaMetadataListener` (house pattern of the recent bundles) |
| §5.3 codes | Added `DRAW_000` (`InvalidValueException`, a value object refused its input) and `DRAW_008` (`IdempotencyKeyReusedException`) | A typed error for invalid values and for a reused idempotency key with other input |
| §3 ports | `ParticipantDirectoryInterface` maps actor → participant (`participantFor`) and checks membership (`isMember`); identity by default | Hosts whose participant refs differ from user identifiers (first consumer app: memberships) |
| §7 `configure(scope, ?Money, ?date, mode, actor)` | `configure(scope, actor, ?budget, ?date, ?mode, ?drawId)`; `forgetScope`, `exportParticipantData`, `purge` are operations too | Named optional arguments; GDPR and maintenance reachable from host code, not only the console |
| §12 export bridge `PersonalDataExportProviderInterface` | Plain operation `exportParticipantData()`; bridge in 0.2 | No UserKit dependency in 0.1 |
| §12 erasure | Also replaces the ref in `created_by` / `drawn_by` | Those columns may hold the same person |
| §5.2 `inferable` (n ≤ 3) | n ≤ 3 **or** an exact count of 1 valid assignment | A single valid assignment is fully deducible too |
| §2 locales (7) | 10 (en, es, ca, eu, gl, fr, pt, it, de, nl) | House minimum (REQ-I18N-002) |
| §2 demos Symfony 7.4 + 8.2 | One demo, Symfony 8.2 / PHP 8.5 / MySQL 9.7 | House demo layout (one `demo/symfony8`); Symfony 7.4 is covered by the CI matrix |
| §9 console event "channel console" | The console calls `canForActor(system, …)` then the same event (actor `system`, no user) | Listeners tell the console apart by the `system` actor |
| §11 exclusions are trusted organizer input | `run()` refuses exclusions that leave a participant fewer than two possible recipients or givers when n ≥ 3 (`DRAW_009`, 422, new code) | Security audit QDA-1 / QDA-8: an organizer could force a pair (and learn it) with exclusions, and a hostile exclusion list should be refused before any graph work |
| §5.2 `inferable` | Also true when exclusions force a pair (exact in derangement mode; exact in single-cycle mode up to `exact_cycle_max_participants`, matching test above); stored on the version (`inferable` column) so `status()` and replays return it | QDA-1: a forced pair is deducible by whoever knows the exclusions |
| §8.1 / Q-DK-9 digests SHA-256 | HMAC-SHA-256 keyed from `kernel.secret`; `exclusions_digest` nullable (cleared by erasure) | QDA-3: refs are short and guessable, a plain hash can be brute-forced from a database dump; the digests are only compared for idempotent replays |
| §10 events and audit "after the commit" | Inside a host transaction they wait for the host's outermost commit (DBAL middleware marks, boundaries run at level 0); a host rollback of a nested part (DBAL savepoint) drops the work held inside it; DBAL 3 without savepoints is refused inside an open transaction | QDA-4: a savepoint release is not a commit; nothing runs inside the driver commit, so listeners may write on the same connection |
| §12 erasure | `forgetActor()` (and the command's `--actor`) erases an organizer's ref in `created_by` / `drawn_by`; erasure recomputes the participants digest with the placeholder and clears the exclusions digest; `exportParticipantData()` returns a `ParticipantDataExport` with the organized draws too | QDA-2 |
| §9 guard | With a user in the token, the actor passed must be the checker's `actorFor(user)` | QDA-7: no acting as another actor |
| §14 settings | Every setting is env-only (REQ-RUNTIME-004 rule 6), no settings port; `retention.superseded_days` (deletes data) and `security.organizer_can_view_all` (privacy) fail closed at compile time | Same classification as the house accepted for JoinLinkKit; see [CONFIGURATION.md](CONFIGURATION.md#runtime-settings) |
