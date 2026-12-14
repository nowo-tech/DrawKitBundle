<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Tests\Integration\Database;

use Doctrine\DBAL\Connection;
use Nowo\DrawKitBundle\Application\DrawKitSettings;
use Nowo\DrawKitBundle\Application\DrawOperations;
use Nowo\DrawKitBundle\Domain\Draw\DrawRequest;
use Nowo\DrawKitBundle\Domain\Exception\StaleDrawVersionException;
use Nowo\DrawKitBundle\Domain\Model\IdempotencyKey;
use Nowo\DrawKitBundle\Infrastructure\Dbal\DbalDrawStore;
use Nowo\DrawKitBundle\Infrastructure\Dbal\TableNames;
use Nowo\DrawKitBundle\Tests\Support\TestDatabase;
use Nowo\TransactionContract\ConcurrencyConflict;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;

use function dirname;
use function fgets;
use function is_array;
use function is_resource;
use function json_decode;
use function json_encode;
use function proc_close;
use function proc_open;
use function str_starts_with;
use function substr;
use function trim;
use function usleep;

use const JSON_THROW_ON_ERROR;
use const PHP_BINARY;

/**
 * Two connections on a real database server, through the production write runner (REQ-RUNTIME-003, QDA-5). The
 * races run in two processes (tests/Support/race-child.php holds its transaction open after a chosen step), so each
 * side really waits on the other's locks: the same idempotency key twice, a reveal during a redo, two first inserts of
 * one scope, and a deadlock the write unit replays. Skipped on SQLite (one writer at a time).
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
        // The other process holds its locks for 1.5 s: this side waits up to 15 s.
        self::lockWait($this->connection, 15);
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
    public function aRedoUnderAnotherRedoLockGivesUpAfterTheReplaysAndIsThenStale(): void
    {
        TestDatabase::shortLockWait($this->connection);
        $operations = $this->real();
        $draw       = $operations->configure(self::plan(), self::actor('org'));
        $people     = self::people('a', 'b', 'c', 'd');
        $operations->run(new DrawRequest($draw->id, $people, self::actor('org')));

        // The other connection holds the row lock: every attempt waits about a second, then the unit gives up.
        $this->other->beginTransaction();
        self::assertNotNull((new DbalDrawStore($this->other, new TableNames()))->lock($draw->id));
        try {
            $operations->run(new DrawRequest($draw->id, $people, self::actor('org'), 1, true));
            self::fail('The lock was not taken.');
        } catch (ConcurrencyConflict $conflict) {
            self::assertSame(3, $conflict->attempts);
        }
        $this->other->rollBack();
        self::assertSame(1, $this->store->find($draw->id)?->currentVersion, 'nothing written');

        // Another redo moved the draw on; this request, prepared against version 1, is now stale.
        $this->other->executeStatement('UPDATE nowo_draw SET current_version = 2 WHERE id = ?', [$draw->id->value]);
        $this->expectException(StaleDrawVersionException::class);
        $operations->run(new DrawRequest($draw->id, $people, self::actor('org'), 1, true));
    }

    #[Test]
    public function theSameIdempotencyKeyInTwoProcessesDrawsOnce(): void
    {
        $operations = $this->real();
        $draw       = $operations->configure(self::plan(), self::actor('org'));
        $child      = $this->child(['action' => 'run', 'draw' => $draw->id->value, 'people' => ['a', 'b', 'c', 'd'], 'key' => 'same-key', 'hold_after' => 'storeVersion', 'hold_ms' => 1500]);
        $this->waitFor($child, 'HOLDING');

        // Waits on the child's row lock, then finds the child's version under the key: a replay, not a second draw.
        $mine   = $operations->run(new DrawRequest($draw->id, self::people('a', 'b', 'c', 'd'), self::actor('org'), idempotencyKey: new IdempotencyKey('same-key')));
        $theirs = $this->childResult($child);

        self::assertSame(['version' => 1, 'replayed' => false, 'locks' => 1], $theirs);
        self::assertSame([1, true], [$mine->version, $mine->replayed]);
        self::assertCount(1, $this->store->versions($draw->id));
        self::assertCount(4, $this->store->assignments($draw->id));
    }

    #[Test]
    public function aRevealDuringARedoWaitsAndRevealsTheNewVersion(): void
    {
        $this->gate->grants['a'] = ['reveal'];
        $operations              = $this->real();
        $draw                    = $operations->configure(self::plan(), self::actor('org'));
        $operations->run(new DrawRequest($draw->id, self::people('a', 'b', 'c'), self::actor('org')));
        $child = $this->child(['action' => 'run', 'draw' => $draw->id->value, 'people' => ['a', 'b', 'c'], 'expected' => 1, 'confirm' => true, 'hold_after' => 'storeVersion', 'hold_ms' => 1500]);
        $this->waitFor($child, 'HOLDING');

        $revealed = $operations->revealOwn($draw->id, self::actor('a'));

        self::assertSame(['version' => 2, 'replayed' => false, 'locks' => 1], $this->childResult($child));
        self::assertSame([2, true], [$revealed->version, $revealed->firstReveal], 'never the superseded version');
        self::assertNull($this->store->findAssignment($draw->id, 1, self::people('a')[0])?->revealedAt);
    }

    #[Test]
    public function twoFirstInsertsOfOneScopeEndWithOneDraw(): void
    {
        $child = $this->child(['action' => 'configure', 'scope' => 'plan-1', 'hold_after' => 'insert', 'hold_ms' => 1500]);
        $this->waitFor($child, 'HOLDING');

        // This insert waits on the child's uncommitted row of the same unique key, then is ignored.
        $mine   = $this->real()->configure(self::plan(), self::actor('org'));
        $theirs = $this->childResult($child);

        self::assertSame($theirs['draw'], $mine->id->value);
        self::assertCount(1, $this->store->findByScope(self::plan()));
    }

    #[Test]
    public function theWriteUnitReplaysARunChosenAsDeadlockVictim(): void
    {
        $operations = $this->real();
        $draw       = $operations->configure(self::plan(), self::actor('org'));
        $operations->run(new DrawRequest($draw->id, self::people('a', 'b', 'c'), self::actor('org')));
        $other = $operations->configure(self::plan('plan-2'), self::actor('org'));
        $heavy = [];
        for ($i = 3; $i <= 8; ++$i) {
            $heavy[] = $operations->configure(self::plan('plan-' . $i), self::actor('org'))->id;
        }
        // This side locks the other draw (and modifies more rows, so the run is the cheaper victim on MySQL).
        $this->connection->beginTransaction();
        foreach ([$other->id, ...$heavy] as $id) {
            $this->connection->executeStatement('UPDATE nowo_draw SET row_version = row_version + 1 WHERE id = ?', [$id->value]);
        }
        $child = $this->child(['action' => 'run', 'draw' => $draw->id->value, 'people' => ['a', 'b', 'c'], 'expected' => 1, 'confirm' => true, 'hold_after' => 'none', 'hold_ms' => 0, 'deadlock_on' => $other->id->value]);
        $this->waitFor($child, 'LOCKED');
        // The child holds the run's draw and waits for the other draw; this side now asks for the run's draw.
        usleep(300_000); // @phpstan-ignore frankenphp.hardening.noBlockingSleep (test only)
        $this->connection->fetchOne('SELECT id FROM nowo_draw WHERE id = ? FOR UPDATE', [$draw->id->value]);
        $this->connection->commit();

        $theirs = $this->childResult($child);
        self::assertSame(['version' => 2, 'replayed' => false, 'locks' => 2], $theirs, 'the victim attempt was replayed once');
        self::assertSame(2, $this->store->find($draw->id)?->currentVersion);
        self::assertCount(2, $this->store->versions($draw->id));
        self::assertCount(6, $this->store->assignments($draw->id));
    }

    #[Test]
    public function twoCreationsOfTheScopeDrawEndWithOne(): void
    {
        $winner = $this->onOther()->configure(self::plan(), self::actor('org'));
        $draw   = $this->real()->configure(self::plan(), self::actor('org'));
        self::assertTrue($draw->id->equals($winner->id));
        self::assertCount(1, $this->store->findByScope(self::plan()));
    }

    /**
     * The operations on the production write runner.
     */
    private function real(): DrawOperations
    {
        return $this->operations(new DrawKitSettings(), writer: TestDatabase::writer($this->connection, null, $this->clock));
    }

    /**
     * The operations of the other connection (same process).
     */
    private function onOther(): DrawOperations
    {
        $store            = $this->store;
        $connection       = $this->connection;
        $this->store      = new DbalDrawStore($this->other, new TableNames());
        $this->connection = $this->other;
        $operations       = $this->operations(writer: TestDatabase::writer($this->other, null, $this->clock));
        $this->store      = $store;
        $this->connection = $connection;

        return $operations;
    }

    /**
     * Starts the other process.
     *
     * @param array<string, mixed> $input
     *
     * @return array{0: resource, 1: resource}
     */
    private function child(array $input): array
    {
        // The child bounds itself: 20 s lock waits and a hold of at most 1.5 s.
        // @phpstan-ignore frankenphp.classic.noUnlimitedIoTimeout
        $process = proc_open([PHP_BINARY, dirname(__DIR__, 2) . '/Support/race-child.php', json_encode($input, JSON_THROW_ON_ERROR)], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($process)) {
            throw new RuntimeException('The other process did not start.');
        }

        return [$process, $pipes[1]];
    }

    /**
     * Reads the other process's output up to `$signal`.
     *
     * @param array{0: resource, 1: resource} $child
     */
    private function waitFor(array $child, string $signal): void
    {
        while (($line = fgets($child[1])) !== false) {
            if (trim($line) === $signal) {
                return;
            }
        }
        throw new RuntimeException('The other process ended before ' . $signal . '.');
    }

    /**
     * The other process's result.
     *
     * @param array{0: resource, 1: resource} $child
     *
     * @return array<string, mixed>
     */
    private function childResult(array $child): array
    {
        $result = null;
        while (($line = fgets($child[1])) !== false) {
            if (str_starts_with($line, 'RESULT ')) {
                $result = json_decode(trim(substr($line, 7)), true, 8, JSON_THROW_ON_ERROR);
            }
        }
        proc_close($child[0]);
        if (!is_array($result)) {
            throw new RuntimeException('The other process gave no result.');
        }

        $typed = [];
        foreach ($result as $key => $value) {
            $typed[(string) $key] = $value;
        }

        return $typed;
    }

    /**
     * Lock waits of the connection give up after `$seconds`.
     */
    private static function lockWait(Connection $connection, int $seconds): void
    {
        $connection->executeStatement(TestDatabase::family($connection) === 'postgresql' ? "SET lock_timeout = '" . $seconds . "s'" : 'SET SESSION innodb_lock_wait_timeout = ' . $seconds);
    }
}
