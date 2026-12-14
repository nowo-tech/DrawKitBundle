# Roadmap

## Table of contents

- [Slices](#slices)
- [0.2.0](#020)
- [Later](#later)
- [Road to 1.0.0](#road-to-100)

The bundle is built from [CONTRACT.md](CONTRACT.md) (section 15). Each 0.x tag waits for its security audit.

## Slices

| Slice | Version | Content | Status |
| --- | --- | --- | --- |
| S0 scaffold | with 0.1.0 | Composer, Docker, Makefile + `release-check`, CI (MySQL 8.4 / 9.x, MariaDB, PostgreSQL, SQLite), PHPStan max, Igor, Rector, CS, Deptrac, coverage gate, Spec Kit baseline, docs set, Flex recipe, strict config tree | Built on `feat/0.1.0` |
| Core | **0.1.0** | Domain, feasibility check, samplers, DBAL store, operations, access pattern, events, audit, console, GDPR operations, demo | Built on `feat/0.1.0`, waiting for the immediate security audit |
| UI | 0.2.0 | Below | Planned |

## 0.2.0

- **Twig reveal component** (UiKit + FormKit): a "Reveal my recipient" button that POSTs with CSRF and fetches the
  result on click (no pair in the initial HTML), `Cache-Control: no-store, private`; status card (version, counts,
  budget, date, inferable warning). Contract Q-DK-8.
- **Cipher bridge**: an `AssignmentCipherInterface` implementation on DoctrineEncrypt or Vault (key rotation
  documented). Contract Q-DK-4.
- **Personal data export bridge** for UserKit-style hosts (`PersonalDataExportProviderInterface`) on top of
  `exportParticipantData()`.
- Per-group organizer visibility: today `organizer_can_view_all` is env-only and fails closed (REQ-RUNTIME-004, privacy
  control); a per-group rule belongs in the host's access checker, which already decides `DRAW_VIEW_ALL` per subject.

## Later

- Optional storage of exclusions for reuse (the host keeps them today; contract Q-DK-9 decided digest only).
- Draw templates (yearly series helper) on top of `one_per_scope: false`.

## Road to 1.0.0

`bundle-req-audit` at 100 % and the REQ-SEC-004 audit; no breaking change planned before 1.0.0.
