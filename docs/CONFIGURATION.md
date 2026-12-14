# Configuration

## Table of contents

- [Full tree with defaults](#full-tree-with-defaults)
- [Keys](#keys)
- [Standard host](#standard-host)
- [DDD host](#ddd-host)
- [Validation](#validation)
- [Runtime settings](#runtime-settings)
- [Translations](#translations)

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

REQ-RUNTIME-004: every setting is **env-only** (rule 6). None is read from the database and the bundle ships no
settings port, because each one is a security or privacy control, deletes data, or decides the schema and the
services. The configuration tree refuses an invalid value when the container compiles, so a bad value fails closed and
never reaches a request. Set the values from environment variables in the host's `config/packages/nowo_draw_kit.yaml`
(for example `superseded_days: '%env(int:DRAW_KIT_SUPERSEDED_DAYS)%'`). The same list is in code as
`DrawKitSettings::SETTINGS`.

| Setting | Type | Default | Secret | Env-only | Why env-only |
| --- | --- | --- | --- | --- | --- |
| `one_per_scope` | bool | `true` | no | yes | Schema slot of the unique key (bootstrap) |
| `default_mode` | `derangement` \| `single_cycle` | `derangement` | no | yes | What a draw guarantees (bootstrap) |
| `limits.min_participants` | int 2..500 | `2` | no | yes | Security control (draw bounds) |
| `limits.max_participants` | int 2..5000 | `500` | no | yes | Security control (CPU bound) |
| `limits.max_exclusions_per_participant` | int 0..100 | `4` | no | yes | Security control (CPU bound) |
| `limits.max_attempts` | int 1..1 000 000 | `10000` | no | yes | Security control (CPU bound) |
| `limits.exact_max_participants` | int 2..18 | `16` | no | yes | Security control (memory and CPU bound) |
| `limits.exact_cycle_max_participants` | int 2..16 | `14` | no | yes | Security control (memory and CPU bound) |
| `retention.superseded_days` | int 0..3650 | `30` | no | yes | Deletes data: a wrong value must fail closed, not purge |
| `security.organizer_can_view_all` | bool | `false` | no | yes | Privacy control: who may see every pair (fails closed) |
| `security.allow_unauthenticated` | bool | `false` | no | yes | Security control |
| `audit.log_reveals` | bool | `true` | no | yes | Security control (audit trail) |

The service ids (`participant_directory`, `scope_resolver`, `cipher`, `random_source`, `security.access_checker`,
`audit.sink`), `doctrine.*` and `transaction.max_replays` are wiring, not settings: they are fixed when the container
compiles.

## Translations

The error messages (`DRAW_*`, `ACCESS_001`, `CONFLICT_001`) are in the translation domain **`NowoDrawKitBundle`**
under the `draw_kit.error.*` keys. They never contain a participant or a pair.

**Locales shipped:** `en` (reference), `es`, `it`, `fr`, `pt`, `de`, `nl` (the house minimum, REQ-I18N-002) and `ca`,
`eu`, `gl`. Each catalogue has exactly the keys of `en`; `make validate-translations` checks it.

**Override a message (REQ-I18N-001).** The application's catalogue wins; the bundle is the fallback for keys you do
not override.

1. Use the same domain: `NowoDrawKitBundle`.
2. Create `translations/NowoDrawKitBundle.<locale>.yaml` in the application.
3. Copy only the keys you want to change:

```yaml
# translations/NowoDrawKitBundle.en.yaml
draw_kit:
  error:
    DRAW_009: 'Each person needs at least two people they could give to, and two who could give to them.'
```

4. Clear the cache (`bin/console cache:clear`).

For a locale the bundle does not ship, add a full `translations/NowoDrawKitBundle.<locale>.yaml` with every key of the
`en` file.
