<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Tests\Integration\Database;

use ArrayObject;
use Doctrine\DBAL\Connection;
use Nowo\DrawKitBundle\Application\DrawOperations;
use Nowo\DrawKitBundle\Domain\Draw\DrawRequest;
use Nowo\DrawKitBundle\Domain\Event\DrawPerformedEvent;
use Nowo\DrawKitBundle\Domain\Exception\StaleDrawVersionException;
use Nowo\DrawKitBundle\Infrastructure\Dbal\AfterCommit\AfterCommitBoundaryListener;
use Nowo\DrawKitBundle\Infrastructure\Dbal\AfterCommit\AfterCommitQueue;
use Nowo\DrawKitBundle\Infrastructure\Dbal\DbalDrawStore;
use Nowo\DrawKitBundle\Infrastructure\Dbal\TableNames;
use Nowo\DrawKitBundle\Tests\Support\TestDatabase;
use PHPUnit\Framework\Attributes\Test;

use function count;

/**
 * A host that calls the bundle inside its own transaction on the same connection, through the production write runner
 * and the after-commit middleware (QDA-4, REQ-ARCH-001 rule 7): the unit runs once as a nested level; the host's
 * rollback undoes it and drops its events and audit; they run after the host's outermost commit, once DBAL is back at
 * nesting level 0, never inside the driver commit; a listener may then write on the same connection.
 */
final class HostTransactionTest extends DatabaseTestCase
{
    private AfterCommitQueue $queue;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection->close();
        $this->queue      = new AfterCommitQueue($this->logger);
        $this->connection = TestDatabase::fresh(afterCommit: $this->queue);
        $this->store      = new DbalDrawStore($this->connection, new TableNames());
    }

    protected function tearDown(): void
    {
        while ($this->connection->isTransactionActive()) {
            $this->connection->rollBack();
        }
        parent::tearDown();
    }

    #[Test]
    public function theHostRollbackUndoesTheRunAndDropsItsEventsAndAudit(): void
    {
        $operations = $this->real();
        $draw       = $operations->configure(self::plan(), self::actor('org'));
        $audits     = count($this->audit->records);
        $this->connection->beginTransaction();
        $operations->run(new DrawRequest($draw->id, self::people('a', 'b', 'c'), self::actor('org')));
        self::assertSame(1, $this->connection->getTransactionNestingLevel());
        self::assertSame([], $this->events->of(DrawPerformedEvent::class), 'dispatched before the host committed');
        $this->connection->rollBack();

        self::assertSame(0, $this->store->find($draw->id)?->currentVersion);
        self::assertSame([], $this->events->of(DrawPerformedEvent::class));
        self::assertCount($audits, $this->audit->records);
        self::assertSame(0, $this->queue->heldCount());
    }

    #[Test]
    public function eventsAndAuditFollowTheHostsOuterCommitAndNeverRunInsideIt(): void
    {
        $operations = $this->real();
        $draw       = $operations->configure(self::plan(), self::actor('org'));
        $this->connection->beginTransaction();
        $this->connection->beginTransaction();
        $operations->run(new DrawRequest($draw->id, self::people('a', 'b', 'c'), self::actor('org')));
        $this->connection->commit();
        self::assertSame(1, $this->queue->heldCount(), 'an inner commit runs nothing');
        $this->connection->commit();
        // Never inside the driver commit: committed, waiting for the next bundle call or the boundary.
        self::assertSame([], $this->events->of(DrawPerformedEvent::class));
        self::assertSame(1, $this->queue->heldCount());

        (new AfterCommitBoundaryListener($this->queue))->onBoundary();

        self::assertCount(1, $this->events->of(DrawPerformedEvent::class));
        self::assertSame('run', $this->audit->records[count($this->audit->records) - 1]->action);
        self::assertSame(0, $this->queue->heldCount());
    }

    #[Test]
    public function theNextBundleWriteRunsWhatTheHostCommitted(): void
    {
        $operations = $this->real();
        $draw       = $operations->configure(self::plan(), self::actor('org'));
        $this->connection->beginTransaction();
        $operations->run(new DrawRequest($draw->id, self::people('a', 'b', 'c'), self::actor('org')));
        $this->connection->commit();

        $operations->configure(self::plan('plan-2'), self::actor('org'));

        self::assertSame(['configure', 'run', 'configure'], $this->audit->actions());
        self::assertSame(0, $this->queue->heldCount());
    }

    #[Test]
    public function aListenerMayWriteOnTheSameConnectionAfterTheHostCommit(): void
    {
        $operations = $this->real();
        $draw       = $operations->configure(self::plan(), self::actor('org'));
        $connection = $this->connection;
        /** @var ArrayObject<int, array{int, bool}> $seen */
        $seen                   = new ArrayObject();
        $this->events->listener = static function (object $event) use ($connection, $operations, $seen): void {
            if (!$event instanceof DrawPerformedEvent) {
                return;
            }
            $seen[] = [$connection->getTransactionNestingLevel(), $connection->isTransactionActive()];
            // A host listener writes through the bundle (its own write unit) and through its own transaction.
            $operations->configure(self::plan('plan-listener'), self::actor('org'));
            $connection->transactional(static fn (Connection $c): int => (int) $c->executeStatement("UPDATE nowo_draw SET updated_at = updated_at WHERE scope_id = 'plan-1'"));
        };

        $this->connection->beginTransaction();
        $operations->run(new DrawRequest($draw->id, self::people('a', 'b', 'c'), self::actor('org')));
        $this->connection->commit();
        self::assertSame([], $seen->getArrayCopy());
        (new AfterCommitBoundaryListener($this->queue))->onBoundary();

        self::assertSame([[0, false]], $seen->getArrayCopy());
        self::assertFalse($this->connection->isTransactionActive());
        self::assertSame(0, $this->connection->getTransactionNestingLevel());
        self::assertCount(1, $this->store->findByScope(self::plan('plan-listener')));
        self::assertSame(1, $this->store->find($draw->id)?->currentVersion);
        self::assertSame(0, $this->queue->heldCount());
    }

    #[Test]
    public function aRolledBackHostSavepointDropsTheWorkHeldInsideIt(): void
    {
        // QDA-v-1: the host rolls back only its nested part (a savepoint), then commits the outer transaction.
        $operations = $this->real();
        $draw       = $operations->configure(self::plan(), self::actor('org'));
        $this->connection->beginTransaction();
        $this->connection->beginTransaction();
        $operations->run(new DrawRequest($draw->id, self::people('a', 'b', 'c'), self::actor('org')));
        self::assertSame(1, $this->queue->heldCount());
        $this->connection->rollBack();
        self::assertSame(0, $this->queue->heldCount(), 'dropped with the savepoint');
        $this->connection->commit();
        (new AfterCommitBoundaryListener($this->queue))->onBoundary();

        self::assertSame(0, $this->store->find($draw->id)?->currentVersion, 'the version was never stored');
        self::assertSame([], $this->events->of(DrawPerformedEvent::class));
        self::assertSame(['configure'], $this->audit->actions());
    }

    #[Test]
    public function workOfAReleasedSavepointSurvivesALaterSavepointRollbackAtTheSameLevel(): void
    {
        $operations = $this->real();
        $draw       = $operations->configure(self::plan(), self::actor('org'));
        $this->connection->beginTransaction();
        $this->connection->beginTransaction();
        $operations->run(new DrawRequest($draw->id, self::people('a', 'b', 'c'), self::actor('org')));
        $this->connection->commit();
        // A second nested part at the same level, rolled back: the released run belongs to the outer level now.
        $this->connection->beginTransaction();
        $this->connection->executeStatement('UPDATE nowo_draw SET row_version = row_version WHERE id = ?', [$draw->id->value]);
        $this->connection->rollBack();
        self::assertSame(1, $this->queue->heldCount());
        $this->connection->commit();
        (new AfterCommitBoundaryListener($this->queue))->onBoundary();

        self::assertSame(1, $this->store->find($draw->id)?->currentVersion);
        self::assertCount(1, $this->events->of(DrawPerformedEvent::class));
        self::assertSame(['configure', 'run'], $this->audit->actions());
    }

    #[Test]
    public function aRefusedOperationLeavesTheHostTransactionUsable(): void
    {
        $operations = $this->real();
        $draw       = $operations->configure(self::plan(), self::actor('org'));
        $this->connection->beginTransaction();
        try {
            $operations->run(new DrawRequest($draw->id, self::people('a', 'b'), self::actor('org'), 3, true));
            self::fail('A stale version was accepted.');
        } catch (StaleDrawVersionException) {
            self::assertSame(1, $this->connection->getTransactionNestingLevel());
        }
        $operations->run(new DrawRequest($draw->id, self::people('a', 'b'), self::actor('org')));
        $this->connection->commit();
        (new AfterCommitBoundaryListener($this->queue))->onBoundary();
        self::assertSame(1, $this->store->find($draw->id)?->currentVersion);
        self::assertSame(['configure', 'run'], $this->audit->actions());
    }

    /**
     * The operations on the production write runner and the middleware connection.
     */
    private function real(): DrawOperations
    {
        return $this->operations(writer: TestDatabase::writer($this->connection, $this->queue, $this->clock, $this->logger));
    }
}
