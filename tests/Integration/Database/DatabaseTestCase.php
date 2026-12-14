<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Tests\Integration\Database;

use Doctrine\DBAL\Connection;
use Nowo\DrawKitBundle\Application\AssignmentSampler;
use Nowo\DrawKitBundle\Application\DrawKitSettings;
use Nowo\DrawKitBundle\Application\DrawOperations;
use Nowo\DrawKitBundle\Domain\Model\ActorRef;
use Nowo\DrawKitBundle\Domain\Model\DrawScope;
use Nowo\DrawKitBundle\Domain\Model\ParticipantRef;
use Nowo\DrawKitBundle\Domain\Port\AssignmentCipherInterface;
use Nowo\DrawKitBundle\Domain\Port\DrawScopeResolverInterface;
use Nowo\DrawKitBundle\Domain\Port\ParticipantDirectoryInterface;
use Nowo\DrawKitBundle\Domain\Port\WriteRunnerInterface;
use Nowo\DrawKitBundle\Infrastructure\Dbal\DbalDrawStore;
use Nowo\DrawKitBundle\Infrastructure\Dbal\TableNames;
use Nowo\DrawKitBundle\Infrastructure\Support\AnyScopeResolver;
use Nowo\DrawKitBundle\Infrastructure\Support\IdentityParticipantDirectory;
use Nowo\DrawKitBundle\Testing\SeededRandomSource;
use Nowo\DrawKitBundle\Tests\Fixtures\RecordingAuditSink;
use Nowo\DrawKitBundle\Tests\Fixtures\RecordingDispatcher;
use Nowo\DrawKitBundle\Tests\Fixtures\RecordingLogger;
use Nowo\DrawKitBundle\Tests\Fixtures\ScriptedGate;
use Nowo\DrawKitBundle\Tests\Fixtures\SequentialIds;
use Nowo\DrawKitBundle\Tests\Fixtures\TransactionalWriteRunner;
use Nowo\DrawKitBundle\Tests\Support\TestDatabase;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * A fresh database per test (SQLite, or the CI matrix through `NOWO_TEST_DATABASE_URL`) with the bundle's tables
 * (XML mapping, prefix `nowo_`), the DBAL store and the operations built by hand on a MockClock and a seeded source.
 */
abstract class DatabaseTestCase extends TestCase
{
    protected Connection $connection;

    protected DbalDrawStore $store;

    protected MockClock $clock;

    protected RecordingAuditSink $audit;

    protected RecordingDispatcher $events;

    protected RecordingLogger $logger;

    protected ScriptedGate $gate;

    protected function setUp(): void
    {
        $this->connection = TestDatabase::fresh();
        $this->store      = new DbalDrawStore($this->connection, new TableNames());
        $this->clock      = new MockClock('2026-12-01 10:00:00.123456', 'Europe/Madrid');
        $this->audit      = new RecordingAuditSink();
        $this->events     = new RecordingDispatcher();
        $this->logger     = new RecordingLogger();
        $this->gate       = new ScriptedGate(['org' => ['*']]);
    }

    protected function tearDown(): void
    {
        if (isset($this->connection)) {
            $this->connection->close();
        }
    }

    /**
     * The operations under test.
     */
    protected function operations(
        DrawKitSettings $settings = new DrawKitSettings(),
        ?ParticipantDirectoryInterface $directory = null,
        ?DrawScopeResolverInterface $scopes = null,
        ?AssignmentCipherInterface $cipher = null,
        ?WriteRunnerInterface $writer = null,
        int $seed = 1,
    ): DrawOperations {
        return new DrawOperations(
            $this->store,
            $writer ?? new TransactionalWriteRunner($this->connection),
            new AssignmentSampler(new SeededRandomSource($seed), $settings),
            $this->gate,
            $directory ?? new IdentityParticipantDirectory(),
            $scopes ?? new AnyScopeResolver(),
            $this->audit,
            new SequentialIds(),
            $this->clock,
            $settings,
            $cipher,
            $this->events,
            $this->logger,
            'draw-kit-test',
        );
    }

    /**
     * The plan scope of the tests.
     */
    protected static function plan(string $id = 'plan-1'): DrawScope
    {
        return new DrawScope('plan', $id);
    }

    /**
     * Participant refs.
     *
     * @return list<ParticipantRef>
     */
    protected static function people(string ...$names): array
    {
        $refs = [];
        foreach ($names as $name) {
            $refs[] = new ParticipantRef($name);
        }

        return $refs;
    }

    protected static function actor(string $name): ActorRef
    {
        return new ActorRef($name);
    }
}
