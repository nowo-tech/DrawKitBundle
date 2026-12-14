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
| `forgetParticipant` | draw row `FOR UPDATE`, one unit per draw | draw still exists | rewrite rows, replace `created_by` / `drawn_by`, recompute digests |
| `forgetActor` | draw row `FOR UPDATE`, one unit per draw | draw still exists | replace `created_by` / `drawn_by` |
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
| Erasure racing a run | Serialised on the draw row; a run that commits after the erasure stores the refs the host passed (see [PRIVACY.md](PRIVACY.md#erasure)) |
| Two first inserts of one scope at once | The second insert waits on the first's uncommitted unique-key row, then is ignored and configures the winner |
| A run chosen as deadlock victim | The write unit rolls back and replays it (fresh lock, fresh checks) up to `transaction.max_replays` |

## Host transactions

The bundle writes on its own connection (the entity manager's connection of `doctrine.entity_manager`). When the host
already has a transaction open on that connection, the unit uses a savepoint; on PostgreSQL a failed statement rolls
back to it. On **DBAL 3** set `use_savepoints: true` on the DoctrineBundle connection (DBAL 4 always uses savepoints):
without it a refused bundle call (`DRAW_005`, `DRAW_006`, …) inside your transaction would mark the whole transaction
rollback-only, so the bundle refuses to join an open transaction on DBAL 3 without savepoints (`LogicException` naming
`use_savepoints`). The bundle never flushes, clears or resets an entity manager.

**Events and audit after the host's commit (QDA-4).** Inside a host transaction the unit's commit is only a savepoint
release, so the events and the audit record wait for the host's outermost commit; a host rollback drops them. The
bundle registers a DBAL middleware (`doctrine.middleware`) that only **marks** the waiting work as committed when the
driver commits; nothing runs inside the driver's `commit()`. The work runs once DBAL is back at nesting level 0 with
no transaction active:

- at the next bundle write on that connection, or
- at the end of the main request (`kernel.finish_request`, `kernel.terminate`), of a console command
  (`console.terminate`) or of a Messenger message (`WorkerMessageHandledEvent` / `WorkerMessageFailedEvent`).

So a listener may write on the same connection, including through the bundle.

**Nested host transactions.** Each held item remembers the nesting level it was held at. When the host rolls back only
a nested part (DBAL's `ROLLBACK TO SAVEPOINT DOCTRINE_<n>`), the work held at that level or deeper is dropped with it,
so no event or audit record describes a version that was never stored; when the host commits a nested part (`RELEASE
SAVEPOINT`), its work moves to the enclosing level. The middleware recognises the savepoint names DBAL generates
(`DOCTRINE_<n>` on DBAL 4, `DOCTRINE2_SAVEPOINT_<n>` on DBAL 3); savepoints a host creates by hand with other names
are not tracked. On a platform that does not release savepoints, work released from level *n* still counts as level
*n*, so a later rollback of a new level-*n* savepoint drops it too (a lost event, never a wrong one).

**Closing the connection.** Work the host committed but that has not run yet is lost if the host closes the
connection (`Connection::close()`) before the next bundle write or boundary: the queue is keyed by the native
connection, which goes away. Call `AfterCommitQueue::drain()` (service `Nowo\DrawKitBundle\Infrastructure\Dbal\AfterCommit\AfterCommitQueue`)
before closing a connection by hand. Work still waiting at a boundary
because the host never committed (or left a transaction open) is dropped with a warning on the `draw_kit` channel, and
`kernel.reset` clears the queue between worker requests. Without a host transaction, events and audit run right after
the bundle's own commit, as before.

## Tests

`tests/Integration/Database/ConcurrencyTest` (MySQL 8.4, MySQL 9.x, MariaDB 11.4, PostgreSQL 17, and a DBAL 3 cell in
CI) runs through the production `DbalWriteRunner`. The true races use a second PHP process
(`tests/Support/race-child.php`) that holds its transaction open after a chosen step, so each side waits on the
other's locks:

- the same idempotency key in two processes draws once (the second is a replay);
- a reveal during a redo waits and reveals the new version, never the superseded one;
- two first inserts of one scope end with one draw;
- a run chosen as deadlock victim is replayed by the write unit and succeeds;
- a redo under another connection's lock gives up after the replays (`CONFLICT_001`), then is stale (`DRAW_006`).

`HostTransactionTest` covers a host transaction on the same connection through the middleware: rollback drops events
and audit, nothing runs inside the driver commit, the next bundle write or the boundary runs the work, and a listener
writes on the same connection at level 0. `DrawOperationsTest` covers the lost insert race and a draw deleted between
load and lock with a store double.
