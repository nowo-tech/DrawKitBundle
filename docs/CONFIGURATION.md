# Configuration

## Table of contents

- [Full tree with defaults](#full-tree-with-defaults)
- [Keys](#keys)
- [Standard host](#standard-host)
- [DDD host](#ddd-host)
- [Validation](#validation)
- [Runtime settings](#runtime-settings)

Root key `nowo_draw_kit`. The tree is strict: unknown keys, out-of-range values and inconsistent combinations fail the
container build (REQ-SF-006).

## Full tree with defaults

```yaml
nowo_draw_kit:
    one_per_scope: true                 # one draw per scope (unique key); false allows several (a yearly series)
    default_mode: derangement           # derangement | single_cycle (mode of new draws)
    participant_directory: ~            # ParticipantDirectoryInterface service; null = identity (actor value = participant ref)
    scope_resolver: ~                   # DrawScopeResolverInterface service; null = every well-formed scope exists
    cipher: ~                           # AssignmentCipherInterface service; null = recipients stored as plain refs
    random_source: ~                    # tests only (kernel.environment test): a RandomSourceInterface service
    doctrine:
        entity_manager: ~               # entity manager whose connection holds the tables (null = the host default)
        table_prefix: nowo_             # ^[a-z][a-z0-9_]{0,15}$ or empty: <prefix>draw, <prefix>draw_version, <prefix>draw_assignment
        mapping: xml                    # xml | attribute (read-only mapping of the tables)
    transaction:
        max_replays: 3                  # 1..10 attempts after a deadlock / lock wait timeout (then CONFLICT_001)
    limits:
        min_participants: 2             # 2..500
        max_participants: 500           # 2..5000
        max_exclusions_per_participant: 4   # 0..100; total exclusions ≤ this × n
        max_attempts: 10000             # 1..1 000 000 rejection attempts before the exact sampler
        exact_max_participants: 16      # 2..18, exact derangement sampler cap (O(2ⁿ·n))
        exact_cycle_max_participants: 14    # 2..16, exact single-cycle sampler cap (O(2ⁿ·n²))
    retention:
        superseded_days: 30             # 0..3650, then nowo:draw-kit:purge deletes superseded versions
    security:
        access_checker: ~               # DrawKitAccessCheckerInterface service; null = deny everything; allow_all = demos
        allow_unauthenticated: false    # required for allow_all
        organizer_can_view_all: false   # only then can a checker grant DRAW_VIEW_ALL (every view audited)
    audit:
        auditkit: true                  # AuditKit action log when nowo-tech/audit-kit-bundle is installed
        sink: ~                         # DrawAuditSinkInterface service (overrides PSR-3 / AuditKit)
        log_level: notice               # PSR-3 level of the default audit sink
        log_reveals: true               # log each reveal at info (draw id, version, first reveal); never audited
```

## Keys

| Key | Default | Notes |
| --- | --- | --- |
| `one_per_scope` | `true` | Enforced by the unique key `(scope_kind, scope_id, scope_slot)`; `configure()` of a scope that already has a draw updates it |
| `default_mode` | `derangement` | A draw keeps its mode; `configure(…, mode: …)` changes it for the next run |
| `participant_directory` | identity | Maps the actor to the participant ref (`revealOwn`, `status`) and checks membership of every participant of a run (`DRAW_002`) |
| `scope_resolver` | any scope | `configure()` refuses scopes the resolver does not know (`ACCESS_001`) |
| `cipher` | none | Seals each stored recipient with the context `draw-id|version|giver`; stored value ≤ 255 bytes |
| `random_source` | `random_int()` | The compiler pass refuses it outside `kernel.environment: test` |
| `doctrine.*` | default EM, `nowo_`, `xml` | The mapping is prepended on that entity manager so schema tools and migrations see the tables |
| `limits.*` | see tree | DoS bounds; `min_participants > max_participants` fails the build |
| `retention.superseded_days` | 30 | `0` purges every superseded version at the next purge |
| `security.*` | deny | `allow_all` without `allow_unauthenticated: true` fails the build |
| `audit.*` | PSR-3 / AuditKit | Logger channel `draw_kit` |

## Standard host

```yaml
nowo_draw_kit:
    security:
        access_checker: App\Draw\PlanDrawAccessChecker
```

The identity directory is enough when the participant refs are the user identifiers.

## DDD host

```yaml
nowo_draw_kit:
    participant_directory: App\Infrastructure\Draw\MembershipDirectory
    scope_resolver: App\Infrastructure\Draw\PlanScopeResolver
    cipher: App\Infrastructure\Draw\DrawCipher
    doctrine:
        entity_manager: draw
        table_prefix: acme_
    security:
        access_checker: App\Infrastructure\Draw\DrawAccessChecker
    audit:
        sink: App\Infrastructure\Audit\DrawAuditSink
```

## Validation

Every range above is checked by the tree; the cross-field rules are `limits.min_participants ≤ max_participants` and
`allow_all ⇒ allow_unauthenticated`. The random source pass and the audit sink pass run at compile time.

## Runtime settings

REQ-RUNTIME-004: none of the 0.1 settings is switchable at runtime; all are structural. `organizer_can_view_all` may
become a provider-backed setting later ([ROADMAP.md](ROADMAP.md)).
