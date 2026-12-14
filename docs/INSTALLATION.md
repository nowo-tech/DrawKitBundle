# Installation

## Table of contents

- [Require the package](#require-the-package)
- [Register the bundle](#register-the-bundle)
- [Create the tables](#create-the-tables)
- [Map the access](#map-the-access)
- [Supported databases](#supported-databases)
- [Optional packages](#optional-packages)

## Require the package

```bash
composer require nowo-tech/draw-kit-bundle
```

## Register the bundle

With Symfony Flex the recipe adds the bundle to `config/bundles.php` and writes `config/packages/nowo_draw_kit.yaml`.
Without Flex:

```php
// config/bundles.php
return [
    // ...
    Nowo\DrawKitBundle\NowoDrawKitBundle::class => ['all' => true],
];
```

DoctrineBundle and FrameworkBundle must be registered before it.

## Create the tables

The bundle prepends a read-only mapping of its three tables on the configured entity manager, so Doctrine sees them:

```bash
# Doctrine Migrations
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate

# or, in development
php bin/console doctrine:schema:update --force
```

| Table | Content |
| --- | --- |
| `<prefix>draw` | One row per draw: scope, mode, budget, date, current version, row version, creator, timestamps; unique `(scope_kind, scope_id, scope_slot)` |
| `<prefix>draw_version` | One row per version: participant count, participants and exclusions digests (HMAC keyed from `kernel.secret`; the exclusions digest is cleared by an erasure), algorithm, attempts, `inferable`, status, drawn by / at, superseded at, idempotency key (unique per draw) |
| `<prefix>draw_assignment` | One row per giver and version: stored recipient (plain ref or ciphertext), revealed at; primary key `(draw_id, version, giver_ref)`, unique `(draw_id, version, recipient_ref)` |

The bundle keys its stored digests with `kernel.secret` (`framework.secret`, usually `APP_SECRET`): it must not be
empty, or the first run fails with a `LogicException`.

The default prefix is `nowo_` (`doctrine.table_prefix`). Identifier columns use binary NO PAD collations on MySQL /
MariaDB (`utf8mb4_0900_bin` / `utf8mb4_nopad_bin`) so refs compare byte for byte. The bundle ships no migrations.

The bundle registers a DBAL middleware (`doctrine.middleware`, all connections) that only tracks commits, so events
and audit wait for your outermost commit when you call the bundle inside your own transaction
([CONCURRENCY.md](CONCURRENCY.md#host-transactions)).

## Map the access

Everything is denied until a checker grants it. Implement `DrawKitAccessCheckerInterface` (see
[USAGE.md](USAGE.md#access)) and set `security.access_checker`.

## Supported databases

MySQL 8.4 and 9.x, MariaDB 11.4, PostgreSQL 16+ and SQLite (development and tests; SQLite has no row locks). The
database suite runs on all of them in CI, on DBAL 4 and DBAL 3 (`^3.8.2`). With DBAL 3, enable savepoints on the
connection (`doctrine.dbal.connections.<name>.use_savepoints: true`) if you call the bundle inside your own
transactions: without them the bundle refuses to join an open transaction (`LogicException`) ([CONCURRENCY.md](CONCURRENCY.md#host-transactions)).

## Optional packages

| Package | Effect |
| --- | --- |
| `symfony/security-bundle` | `DrawKitVoter` (`is_granted('DRAW_REVEAL', subject)`), the logged-in user reaches the checker's `can()` |
| `symfony/translation` | Console errors translated (`NowoDrawKitBundle` domain) |
| `nowo-tech/audit-kit-bundle` | Audit entries in AuditKit's action log (`audit.auditkit: true`) |
| `nowo-tech/currency-kit-bundle` | Currency codes and formatting of the budget in your templates |
