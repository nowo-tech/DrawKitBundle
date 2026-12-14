# Draw Kit Bundle

[![CI](https://github.com/nowo-tech/DrawKitBundle/actions/workflows/ci.yml/badge.svg)](https://github.com/nowo-tech/DrawKitBundle/actions/workflows/ci.yml) [![Packagist Version](https://img.shields.io/packagist/v/nowo-tech/draw-kit-bundle.svg?style=flat)](https://packagist.org/packages/nowo-tech/draw-kit-bundle) [![Packagist Downloads](https://img.shields.io/packagist/dt/nowo-tech/draw-kit-bundle.svg)](https://packagist.org/packages/nowo-tech/draw-kit-bundle) [![License](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE) [![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php)](https://php.net) [![Symfony](https://img.shields.io/badge/Symfony-7.4%20%7C%208.0%20%7C%208.1%20%7C%208.2-000000?logo=symfony)](https://symfony.com) [![GitHub stars](https://img.shields.io/github/stars/nowo-tech/DrawKitBundle.svg?style=social&label=Star)](https://github.com/nowo-tech/DrawKitBundle) [![Coverage](https://img.shields.io/badge/Coverage-100%25-brightgreen)](#tests-and-coverage)

> ⭐ **Found this useful?** Install it from [Packagist](https://packagist.org/packages/nowo-tech/draw-kit-bundle) and give it a star on [GitHub](https://github.com/nowo-tech/DrawKitBundle): it helps us maintain and improve the project.

**Private gift-exchange ("Secret Santa") draws for Symfony.** Give the bundle two or more participants as opaque
references of your application, optional exclusions (couples, same household, last year's pair) and it draws who
gives to whom: **uniformly over every valid assignment**, with `random_int()`, after a feasibility check that refuses
impossible setups before anything is drawn. Draws are versioned (a redo needs confirmation and the expected version),
each participant reveals **only their own recipient**, and the organizer does not see the pairs unless the host
enables it, every view audited.

**Standard Symfony by default, DDD / hexagonal opt-in:** a standard host calls `DrawOperationsInterface` from its
controllers; a DDD host plugs its own participant directory, scope resolver, access checker, entity manager and
cipher. The public API is interfaces, value objects and events with no Symfony, Doctrine or HTTP types; the three
bundle tables are mapped read-only and written through DBAL, so the bundle never flushes, clears or resets an entity
manager.

> 📋 **Compatible with Symfony 7.4, 8.0, 8.1 and 8.2** · PHP 8.2+ (Symfony 8.x requires PHP 8.4+)

![FrankenPHP Friendly Worker Mode](docs/images/frankenphp-friendly.png)

This bundle is **FrankenPHP worker mode friendly**.

<table>
  <tr>
    <td align="center" width="33%">
      <img src="docs/images/demo/overview.webp" alt="Draw status for the organizer: version, participants and reveal count, no pairs" />
      <br /><sub>Status without pairs</sub>
    </td>
    <td align="center" width="33%">
      <img src="docs/images/demo/organizer.webp" alt="Organizer form: participants, exclusions, mode and redo confirmation" />
      <br /><sub>Run or redo with exclusions</sub>
    </td>
    <td align="center" width="33%">
      <img src="docs/images/demo/reveal.webp" alt="A member sees only their own recipient" />
      <br /><sub>Reveal own recipient only</sub>
    </td>
  </tr>
</table>

## Features

- **Uniform draws**: Fisher–Yates over the participants in canonical (byte) order with `random_int()`, rejection of
  invalid permutations (up to `limits.max_attempts`, default 10 000), then an **exact sampler** (dynamic programming
  over subsets) for small, tightly constrained groups (≤ 16 people, ≤ 14 in single-cycle mode). Every valid
  assignment has the same probability; the test suite checks it with chi-square tests and an exact enumeration of
  every random branch
  ([ARCHITECTURE.md](docs/ARCHITECTURE.md#sampling)).
- **Two modes**: `derangement` (default: everybody gives to someone else, any shape) or `single_cycle` (one loop
  through everybody).
- **Feasibility first**: Hopcroft–Karp perfect matching (Hall's theorem) refuses impossible exclusion sets with
  `DRAW_003` before any random draw; a post-condition verifier re-checks every result before it is stored.
- **Versions**: a draw is stored whole in one transaction under a row lock; a redo needs `confirmRedraw` and the
  expected current version (`If-Match`), supersedes the previous version atomically and makes old results
  unrevealable; idempotency keys make a retried request return the same result.
- **Reveal own only**: `revealOwn()` returns the recipient of the authenticated participant in the current version and
  marks `revealed_at` once; `status()` gives counts, budget, date and an `inferable` flag (groups of 3 or fewer, or a
  pair the exclusions force), never a pair. Exclusions must leave everyone two options (`DRAW_009`).
- **Deny by default**: `DrawKitAccessCheckerInterface` (`can()` for users, `canForActor()` for the console), a
  `nowo_draw_kit.access_check` event that can grant or deny, and a voter with `DRAW_*` attributes; `DRAW_VIEW_ALL` stays
  off unless `security.organizer_can_view_all` is true.
- **Privacy**: events, audit and logs carry ids, versions, counts and digests, never a pair; exclusions are stored only
  as a keyed (HMAC) digest; optional `AssignmentCipherInterface` seals each stored recipient; superseded versions purged after 30
  days; erasure keeps the draw valid with an `erased:<uuid>` placeholder; export of a participant's own data
  ([PRIVACY.md](docs/PRIVACY.md)).
- **Concurrency**: one draw per scope by unique key, `SELECT … FOR UPDATE`, write units with replays, savepoints inside
  a host transaction, events and audit after the host's outermost commit ([CONCURRENCY.md](docs/CONCURRENCY.md)).
- **Console**: `nowo:draw-kit:status`, `nowo:draw-kit:forget-participant`, `nowo:draw-kit:purge`.
- **Audit**: PSR-3 by default, AuditKit bridge when `nowo-tech/audit-kit-bundle` is installed.
- **Translations**: error messages in en, es, ca, eu, gl, fr, pt, it, de, nl.

## Installation

```bash
composer require nowo-tech/draw-kit-bundle
```

With Symfony Flex the recipe registers the bundle and writes `config/packages/nowo_draw_kit.yaml`. Create the three
bundle tables with your migrations or the Doctrine schema tool, then map your access rules in an access checker
([docs/INSTALLATION.md](docs/INSTALLATION.md)).

## Requirements

- PHP >= 8.2, < 8.7 with `ext-json`
- Symfony 7.4, 8.0, 8.1 or 8.2; Doctrine DBAL 3.8+ / 4, ORM 3.7+, DoctrineBundle 2.8+ / 3
- `nowo-tech/transaction-contract` ^1.1, `nowo-tech/transaction-doctrine` ^1.10.1
- MySQL 8.4 / 9.x, MariaDB 11.4, PostgreSQL 16+ or SQLite
- Optional: `symfony/security-bundle` (voter, user actor), `symfony/translation` (translated console messages),
  `nowo-tech/audit-kit-bundle` (audit bridge), `nowo-tech/currency-kit-bundle` (formatting the budget)

## Configuration

Zero configuration denies everything. Map who may do what with your own checker:

```yaml
nowo_draw_kit:
    participant_directory: App\Draw\PlanMemberDirectory   # actor → participant ref, membership
    security:
        access_checker: App\Draw\PlanDrawAccessChecker    # organizer: configure/run/redo; member: reveal/status
```

Every key, its default and its range: [docs/CONFIGURATION.md](docs/CONFIGURATION.md).

## Usage

```php
$draw = $operations->configure(new DrawScope('group', $groupId), $actor, new Money(2000, 'EUR'), new ExchangeDate('2026-12-24'));

$result = $operations->run(new DrawRequest(
    $draw->id,
    [new ParticipantRef($aliceId), new ParticipantRef($bobId), new ParticipantRef($carolId)],
    $actor,
    expectedVersion: $draw->currentVersion,       // from If-Match
    confirmRedraw: $confirmed,
    exclusions: ExclusionSet::none()->symmetric(new ParticipantRef($aliceId), new ParticipantRef($bobId)),
));

$mine = $operations->revealOwn($draw->id, $memberActor);   // answer with Cache-Control: no-store, private
```

The standard and the DDD host paths, every operation and exception code, the HTTP mapping and the console commands:
[docs/USAGE.md](docs/USAGE.md).

## Demo

`demo/symfony8` (Symfony 8.2, PHP 8.5, http://localhost:8271): FrankenPHP worker mode, MySQL 9.7, UiKit layout and
FormKit forms, an organizer page that runs and redoes the draw and a member page that reveals one's own recipient.
Users `org`, `alice`, `bob`, `carol`, `dan`, `eve`, password `demo`. `make -C demo up-symfony8`, then `make test-e2e`
and `make demo-screenshots`. See [docs/DEMO-FRANKENPHP.md](docs/DEMO-FRANKENPHP.md).

## Documentation

- [Installation](docs/INSTALLATION.md)
- [Configuration](docs/CONFIGURATION.md)
- [Usage](docs/USAGE.md)
- [Contributing](docs/CONTRIBUTING.md)
- [Code of Conduct](CODE_OF_CONDUCT.md)
- [Changelog](docs/CHANGELOG.md)
- [Upgrading](docs/UPGRADING.md)
- [Release](docs/RELEASE.md)
- [Security](docs/SECURITY.md)
- [Engram](docs/ENGRAM.md)
- [Spec-driven development](docs/SPEC-DRIVEN-DEVELOPMENT.md)
- [GitHub Spec Kit](docs/SPEC-KIT.md)
- [Roadmap](docs/ROADMAP.md)

### Additional documentation

- [Architecture and algorithm](docs/ARCHITECTURE.md)
- [Concurrency](docs/CONCURRENCY.md)
- [FrankenPHP worker audit](docs/FRANKENPHP-WORKER-AUDIT.md)
- [Privacy](docs/PRIVACY.md)
- [Contract](docs/CONTRACT.md)
- [Demo with FrankenPHP](docs/DEMO-FRANKENPHP.md)
- [GitHub Actions CI](docs/GITHUB_CI.md)
- [PSR evaluation](docs/PSR.md)

## Tests and coverage

- Unit, architecture, integration and database suites (PHPUnit): value objects, the graph, Hopcroft–Karp against the
  exact count on random exclusion sets, both exact samplers, property tests over many seeds and n = 2…40,
  **chi-square uniformity tests** (the 9 derangements of 4 people, two couples, the 24 single cycles of 5 people, the
  rejection and exact samplers alone and mixed, and the production `random_int()` source), the five-member isolation scenario,
  idempotency, cipher, erasure, export and purge, the console commands, the guard / voter / event, the container
  wiring of a standard and a DDD host, a worker test (one kernel, many requests, no leaked grant, flat memory) and a
  source rule banning weak random functions and ORM writes. The database suite runs on SQLite and, in CI, on MySQL 8.4,
  MySQL 9.x, MariaDB 11.4 and PostgreSQL 17, including the two-connection lock tests.
- Coverage:
  - PHP: 100%
  - TS/JS: N/A
  - Python: N/A

## License

MIT. See [LICENSE](LICENSE).

## Author

Created by [Héctor Franco Aceituno](https://github.com/HecFranco) at [Nowo.tech](https://nowo.tech).
