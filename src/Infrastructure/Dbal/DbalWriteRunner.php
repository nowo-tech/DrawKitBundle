<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Infrastructure\Dbal;

use Closure;
use Doctrine\DBAL\Connection;
use LogicException;
use Nowo\DrawKitBundle\Domain\Port\WriteRunnerInterface;
use Nowo\DrawKitBundle\Infrastructure\Dbal\AfterCommit\AfterCommitQueue;
use Nowo\TransactionContract\TransactionRunnerInterface;
use Nowo\TransactionDoctrine\WriteUnit\WriteUnitInterface;

use function interface_exists;
use function is_object;

/**
 * A transaction-doctrine write unit (replay after a deadlock, lock-wait timeout or serialization failure; 3 attempts,
 * full jitter; `ConcurrencyConflict` after the last one, `committed: true` when an attempt had committed) around one
 * DBAL transaction on the bundle's connection (`DoctrineTransactionRunner::forConnection()`: savepoint-aware nesting,
 * leftover levels rolled back). Inside a host transaction the unit runs once, as a nested level. No entity manager is
 * touched (the unit's registry holds none, {@see ConnectionOnlyRegistry}). The work re-reads what it changes on every
 * attempt (it starts with the draw's row lock), so a replay never acts on what a failed attempt saw.
 *
 * {@see afterCommit()} holds events and audit when the unit joined a host transaction (REQ-ARCH-001 rule 7, QDA-4),
 * through the {@see AfterCommitQueue} of the connection's middleware: dropped if the host rolls back, run after its
 * commit once the connection is back at nesting level 0 (at the next write of the bundle or at the end of the request,
 * command or message). Never inside the driver commit.
 */
final readonly class DbalWriteRunner implements WriteRunnerInterface
{
    /**
     * @param WriteUnitInterface $writeUnit the bundle's write unit
     * @param TransactionRunnerInterface $transactions `DoctrineTransactionRunner::forConnection()` on the same connection
     * @param Connection|null $connection the bundle's connection (needed to hold work inside a host transaction)
     * @param AfterCommitQueue|null $afterCommit the queue of the connection's {@see AfterCommit\AfterCommitMiddleware}
     */
    public function __construct(
        private WriteUnitInterface $writeUnit,
        private TransactionRunnerInterface $transactions,
        private ?Connection $connection = null,
        private ?AfterCommitQueue $afterCommit = null,
    ) {
    }

    /**
     * {@inheritDoc}
     */
    public function write(callable $work): mixed
    {
        // Work of an earlier host transaction that has committed since runs first (only at nesting level 0).
        $this->afterCommit?->drain();
        if ($this->connection instanceof Connection) {
            self::requireSavepoints($this->connection, interface_exists('Doctrine\\DBAL\\VersionAwarePlatformDriver'));
        }

        return $this->writeUnit->run(fn (): mixed => $this->transactions->run($work));
    }

    /**
     * QDA-v-2: on DBAL 3 (`$dbal3`), joining an open host transaction needs savepoints; without them a refused call
     * (`DRAW_005`, `DRAW_006`, …) would mark the host's whole transaction rollback-only. DBAL 4 always uses savepoints.
     *
     * @throws LogicException when DBAL 3 nests without savepoints inside an open transaction
     */
    public static function requireSavepoints(Connection $connection, bool $dbal3): void
    {
        if ($dbal3 && $connection->isTransactionActive() && !$connection->getNestTransactionsWithSavepoints()) {
            throw new LogicException('Draw kit joins host transactions with savepoints: set use_savepoints: true on the Doctrine DBAL connection (DBAL 3).');
        }
    }

    /**
     * {@inheritDoc}
     */
    public function afterCommit(callable $work): void
    {
        if ($this->connection instanceof Connection && $this->afterCommit instanceof AfterCommitQueue && $this->connection->isTransactionActive()) {
            $native = $this->connection->getNativeConnection();
            if (is_object($native) && $this->afterCommit->observes($native)) {
                $this->afterCommit->hold($native, $this->connection, Closure::fromCallable($work));

                return;
            }
        }
        $this->afterCommit?->drain();
        $work();
    }
}
