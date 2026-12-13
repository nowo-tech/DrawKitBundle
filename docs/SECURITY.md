# Security

## Table of contents

- [Scope](#scope)
- [Attack surface](#attack-surface)
- [Threat model](#threat-model)
- [Access](#access)
- [Randomness](#randomness)
- [Exact identifiers](#exact-identifiers)
- [Secrets and cryptography](#secrets-and-cryptography)
- [Logging](#logging)
- [Limits, DoS and timeouts](#limits-dos-and-timeouts)
- [CSRF and HTTP](#csrf-and-http)
- [Dependencies and updates](#dependencies-and-updates)
- [Residual risks](#residual-risks)
- [Release security checklist (12.4.1)](#release-security-checklist-1241)
- [Reporting](#reporting)

## Scope

The bundle's PHP code (operations, samplers, storage, guard, voter, console). The demo is a development tool and is
not part of the published package.

## Attack surface

0.1 ships **no controllers, routes or templates**. The surface is the PHP API the host calls
(`DrawOperationsInterface`), the voter attributes and three console commands. The host exposes operations on its own
routes and is responsible for authentication, CSRF and response headers there.

## Threat model

| Threat | Control |
| --- | --- |
| A member reads someone else's result | `revealOwn()` takes the actor, never a target; the directory maps actor → participant; only the current version; non-givers get `DRAW_007` (404); P-08 tests |
| The result leaks in a bulk payload or a cache | No pair in `status()`, events, audit or logs; reveal is a separate call answered `no-store, private` (documented) |
| The organizer peeks | `DRAW_VIEW_ALL` refused unless `organizer_can_view_all`; every view audited |
| A biased or predictable draw | `random_int()` only (architecture test), canonical order, chi-square tests; a seeded source is refused outside the test environment |
| The organizer re-rolls for a wanted pair | Redo needs confirmation and the expected version, is audited with its count; the organizer cannot see pairs by default |
| Stale or double redo | Expected version under `FOR UPDATE`; idempotency keys |
| A database reader sees pairs | Optional `AssignmentCipherInterface`, context bound to the row (`draw|version|giver`) |
| Small-group inference | `inferable` flag (n ≤ 3 or one valid assignment); documented |
| Look-alike refs | Binary NO PAD columns, `===` in PHP (REQ-SEC-006) |
| Denial of service | `max_participants`, exclusion limit, `max_attempts`, exact sampler caps |
| Over-broad default access | Deny-all checker; `allow_all` only with `allow_unauthenticated` |

## Access

See [USAGE.md](USAGE.md#access). The guard asks the checker (`can()` with a user, `canForActor()` without), then the
`nowo_draw_kit.access_check` event; a deny sticks. The bundle adds its own reveal rule (actor must be a giver of the
current version) after the grant.

### Console access policy

`status` runs as `system` through `canForActor()` (deny by default). `forget-participant` (needs `--yes`) and `purge`
are maintenance commands for operators with shell access and are not gated.

## Randomness

`CsprngRandomSource` uses `random_int()` (CSPRNG, unbiased). `random_source` is accepted only when
`kernel.environment` is `test` (`RandomSourcePass`). `SeededRandomSource` reports `isCryptographicallySecure()` false.

## Exact identifiers

Scope ids, participant and actor refs, draw ids and idempotency keys are validated in their value objects (no edge
whitespace, no control or format characters, valid UTF-8, length limits) and compared byte for byte in PHP and in the
database (binary NO PAD collations on MySQL / MariaDB).

## Secrets and cryptography

The bundle handles no secret. SHA-256 is used for digests (participants, exclusions), not for secrecy. Encryption at
rest is the host's `AssignmentCipherInterface` (a bridge is planned for 0.2).

## Logging

Static messages with structured context (draw id, version, counts, digests, actor). Never a recipient, a pair, a
name or the exclusion list. Reveals are logged at info with draw id, version and first-reveal flag only.

## Limits, DoS and timeouts

All limits are in `limits.*` with build-time ranges. The sampler is bounded by `max_attempts × n` operations and the
exact samplers by 2¹⁸·18 (derangement) / 2¹⁶·16² (cycle) steps at the maximum caps. No network call, no process.

## CSRF and HTTP

No HTTP surface in 0.1. Hosts must protect session-authenticated mutations (configure, run, reveal by POST) with CSRF
(REQ-SEC-005) and answer reveals with `Cache-Control: no-store, private`.

## Dependencies and updates

`composer audit` in CI and before every tag; Dependabot groups updates.

## Residual risks

- Participants of groups of 3 or fewer can deduce the whole draw (flagged `inferable`).
- Without a cipher, anyone with database read access sees the pairs.
- The host decides who is organizer and member; a wrong checker grants wrongly.

## Release security checklist (12.4.1)

| # | Item | How |
| --- | --- | --- |
| 1 | SECURITY.md current | This file and [`.github/SECURITY.md`](../.github/SECURITY.md) |
| 2 | `.env` ignored | `.gitignore` covers `.env`; the demo ships `.env.example` with placeholders only |
| 3 | No secrets in the repository | No credential in code, tests, fixtures, demos or docs |
| 4 | Safe configuration and recipe | Deny by default, view-all off, no unauthenticated access |
| 5 | Input / output | Value objects validate every input; no pair in output other than `revealOwn` / `viewAll` |
| 6 | Dependencies | `composer audit` clean |
| 7 | No secrets in logs | Static messages, ids and counts only |
| 8 | Cryptography | CSPRNG for draws; SHA-256 for digests only |
| 9 | Permissions and exposure | Guard / voter / event tests green; no HTTP surface in 0.1 |
| 10 | Limits / DoS | Limit tests green; caps unchanged or documented |
| 11 | AI security audit (REQ-SEC-004) | Immediate audit of 0.1.0 recorded with a passing grade, every blocking finding fixed |

## Reporting

Report vulnerabilities privately by e-mail to **hectorfranco@nowo.tech** or through GitHub Security Advisories of
`nowo-tech/DrawKitBundle`. Please do not open a public issue. See [`.github/SECURITY.md`](../.github/SECURITY.md).
