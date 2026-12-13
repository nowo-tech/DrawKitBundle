# Concurrency

## Table of contents

- [Write units](#write-units)
- [Races and outcomes](#races-and-outcomes)
- [Host transactions](#host-transactions)
- [Tests](#tests)

REQ-RUNTIME-003: every write of the bundle runs in a transaction-doctrine write unit on the bundle's connection
(`DbalWriteRunner`): a transaction (a savepoint inside a host transaction), replays after a deadlock or lock wait
timeout (`transaction.max_replays`, default 3), then `CONFLICT_001`.

## Write units

| Operation | Lock | Checks under the lock | Writes |
| --- | --- | --- | --- |
| `configure` (new) | unique key `(scope_kind, scope_id, scope_slot)` | insert-or-ignore | draw row; a lost race configures the winner |
| `configure` (update) | draw row `FOR UPDATE` | draw still exists | metadata, `row_version + 1` |
| `run` | draw row `FOR UPDATE` | idempotency key, expected version, confirmation | supersede current version, insert version + assignments (multi-row, 150 per statement), advance draw |
| `revealOwn` | draw row `FOR UPDATE` | current version, actor's assignment | `revealed_at` set once (`WHERE revealed_at IS NULL`) |
| `forgetParticipant` | draw row `FOR UPDATE`, one unit per draw | draw still exists | rewrite rows, replace `created_by` / `drawn_by` |
| `forgetScope`, `purge` | none (deletes by key, batches of 500) | — | delete |

Sampling happens before the unit: no lock is held while drawing. SQLite has no `FOR UPDATE`; it serialises writers
per file.

## Races and outcomes

| Race | Outcome |
| --- | --- |
| Two organizers create the scope's draw | One row (unique key); the loser updates the winner's metadata |
| Two organizers redo from the same version | The second waits for the lock, then sees a new current version: `DRAW_006` (412 with `If-Match`) |
| A retried HTTP run with the same idempotency key | The stored version is returned (`replayed: true`), nothing written |
| A reveal racing a redo | The reveal reads the current version under the lock: before the redo it reveals the old version, after it the new one; never a superseded one later |
| Two first reveals of the same giver | One `firstReveal: true` (conditional update) |
| Erasure racing a run | Serialised on the draw row; the next run uses the host's refs |

## Host transactions

The bundle writes on its own connection (the entity manager's connection of `doctrine.entity_manager`). When the host
already has a transaction open on that connection, the unit uses a savepoint; on PostgreSQL a failed statement rolls
back to it. The bundle never flushes, clears or resets an entity manager.

## Tests

`tests/Integration/Database/ConcurrencyTest` (MySQL 8.4, MySQL 9.x, MariaDB 11.4, PostgreSQL 17 in CI): a redo blocked
by a second connection's lock times out, then a redo prepared on the old version is stale (`DRAW_006`); two creations
of the scope's draw end with one draw. `DrawOperationsTest` covers the lost insert race and a draw deleted between
load and lock with a store double.
