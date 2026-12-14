<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Tests\Integration\Database;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Exception\LockWaitTimeoutException;
use Nowo\DrawKitBundle\Application\DrawKitSettings;
use Nowo\DrawKitBundle\Application\DrawOperations;
use Nowo\DrawKitBundle\Domain\Draw\DrawRequest;
use Nowo\DrawKitBundle\Domain\Exception\StaleDrawVersionException;
use Nowo\DrawKitBundle\Domain\Port\WriteRunnerInterface;
use Nowo\DrawKitBundle\Infrastructure\Dbal\DbalDrawStore;
use Nowo\DrawKitBundle\Infrastructure\Dbal\TableNames;
use Nowo\DrawKitBundle\Tests\Support\TestDatabase;
use PHPUnit\Framework\Attributes\Test;

/**
 * Two connections on a real server (contract section 10): a redo waits for the row lock of another one and then
 * sees a stale version (DRAW_006); two creations of the scope's draw end with one draw. Skipped on SQLite (one
 * writer per file).
 */
final class ConcurrencyTest extends DatabaseTestCase
{
    private Connection $other;

    protected function setUp(): void
    {
        if (!TestDatabase::isServer()) {
            self::markTestSkipped('Needs a database server (NOWO_TEST_DATABASE_URL).');
        }
        parent::setUp();
        // Both sides give up a lock wait after one second (PostgreSQL has no default limit, MySQL waits 50 s).
        TestDatabase::shortLockWait($this->connection);
        $this->other = TestDatabase::connection();
        TestDatabase::shortLockWait($this->other);
    }

    protected function tearDown(): void
    {
        if (isset($this->other)) {
            $this->other->close();
        }
        parent::tearDown();
    }

    #[Test]
    public function aRedoUnderAnotherRedoLockWaitsAndIsStale(): void
    {
        $operations = $this->operations(new DrawKitSettings());
        $draw       = $operations->configure(self::plan(), self::actor('org'));
        $people     = self::people('a', 'b', 'c', 'd');
        $operations->run(new DrawRequest($draw->id, $people, self::actor('org')));

        // The other connection holds the lock while this one tries to redo: the lock wait gives up.
        $otherStore = new DbalDrawStore($this->other, new TableNames());
        $this->other->beginTransaction();
        self::assertNotNull($otherStore->lock($draw->id));
        try {
            $operations->run(new DrawRequest($draw->id, $people, self::actor('org'), 1, true));
            self::fail('The lock was not taken.');
        } catch (DriverException $e) {
            // MySQL / MariaDB: LockWaitTimeoutException; PostgreSQL: SQLSTATE 55P03 (lock_timeout).
            self::assertTrue($e instanceof LockWaitTimeoutException || $e->getSQLState() === '55P03');
        }
        if ($this->connection->isTransactionActive()) {
            $this->connection->rollBack();
        }
        $this->other->rollBack();

        // The other connection redoes first; this request, prepared against version 1, is now stale.
        $first = $this->operationsOnOther();
        self::assertSame(2, $first->run(new DrawRequest($draw->id, $people, self::actor('org'), 1, true))->version);
        $this->expectException(StaleDrawVersionException::class);
        $operations->run(new DrawRequest($draw->id, $people, self::actor('org'), 1, true));
    }

    #[Test]
    public function twoCreationsOfTheScopeDrawEndWithOne(): void
    {
        $winner = $this->operationsOnOther()->configure(self::plan(), self::actor('org'));
        $draw   = $this->operations()->configure(self::plan(), self::actor('org'));
        self::assertTrue($draw->id->equals($winner->id));
        self::assertCount(1, $this->store->findByScope(self::plan()));
    }

    private function operationsOnOther(): DrawOperations
    {
        $store            = $this->store;
        $this->store      = new DbalDrawStore($this->other, new TableNames());
        $connection       = $this->connection;
        $this->connection = $this->other;
        $operations       = $this->operations(writer: new class($this->other) implements WriteRunnerInterface {
            public function __construct(private readonly Connection $connection)
            {
            }

            public function write(callable $work): mixed
            {
                return $this->connection->transactional(static fn (): mixed => $work());
            }
        });
        $this->store      = $store;
        $this->connection = $connection;

        return $operations;
    }
}
