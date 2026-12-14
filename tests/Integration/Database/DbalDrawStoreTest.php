<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Tests\Integration\Database;

use DateTimeImmutable;
use LengthException;
use Nowo\DrawKitBundle\Domain\Draw\Draw;
use Nowo\DrawKitBundle\Domain\Draw\DrawAlgorithm;
use Nowo\DrawKitBundle\Domain\Draw\DrawMode;
use Nowo\DrawKitBundle\Domain\Draw\DrawRequest;
use Nowo\DrawKitBundle\Domain\Draw\DrawVersion;
use Nowo\DrawKitBundle\Domain\Draw\DrawVersionStatus;
use Nowo\DrawKitBundle\Domain\Exception\NoAssignmentException;
use Nowo\DrawKitBundle\Domain\Model\ActorRef;
use Nowo\DrawKitBundle\Domain\Model\DrawId;
use Nowo\DrawKitBundle\Domain\Model\ExchangeDate;
use Nowo\DrawKitBundle\Domain\Model\IdempotencyKey;
use Nowo\DrawKitBundle\Domain\Model\Money;
use Nowo\DrawKitBundle\Domain\Model\ParticipantRef;
use Nowo\DrawKitBundle\Infrastructure\Doctrine\Entity\DrawAssignmentRow;
use Nowo\DrawKitBundle\Infrastructure\Doctrine\Entity\DrawRow;
use Nowo\DrawKitBundle\Infrastructure\Doctrine\Entity\DrawVersionRow;
use Nowo\DrawKitBundle\Tests\Support\TestDatabase;
use PHPUnit\Framework\Attributes\Test;

use function sprintf;
use function str_repeat;

/**
 * The DBAL store on the database: unique keys, large groups (chunked inserts), exact byte comparison, limits.
 */
final class DbalDrawStoreTest extends DatabaseTestCase
{
    #[Test]
    public function theScopeKeyRefusesASecondDrawOnlyWhenOnePerScope(): void
    {
        $at   = new DateTimeImmutable('2026-12-01 10:00:00');
        $draw = static fn (string $id): Draw => new Draw(new DrawId($id), self::plan(), DrawMode::Derangement, null, null, 0, 1, new ActorRef('org'), $at, $at);
        self::assertTrue($this->store->insert($draw('0193b8a0-0000-7000-8000-000000000001'), true));
        self::assertFalse($this->store->insert($draw('0193b8a0-0000-7000-8000-000000000002'), true));
        self::assertTrue($this->store->insert($draw('0193b8a0-0000-7000-8000-000000000003'), false));
        self::assertTrue($this->store->insert($draw('0193b8a0-0000-7000-8000-000000000004'), false));
        self::assertCount(3, $this->store->findByScope(self::plan()));
        self::assertSame('0193b8a0-0000-7000-8000-000000000001', $this->store->findByScope(self::plan())[0]->id->value);
    }

    #[Test]
    public function aLargeGroupIsStoredInChunks(): void
    {
        $operations = $this->operations();
        $draw       = $operations->configure(self::plan(), self::actor('org'));
        $people     = [];
        for ($i = 0; $i < 400; ++$i) {
            $people[] = new ParticipantRef(sprintf('member-%03d', $i));
        }
        $result = $operations->run(new DrawRequest($draw->id, $people, self::actor('org')));
        self::assertSame(400, $result->participantCount);
        self::assertSame(DrawAlgorithm::Rejection, $result->algorithm);
        self::assertCount(400, $this->store->assignments($draw->id, 1));
    }

    #[Test]
    public function referencesCompareByteForByte(): void
    {
        $this->gate->grants += ['Ana' => ['reveal'], 'ana' => ['reveal']];
        $operations = $this->operations();
        $draw       = $operations->configure(self::plan(), self::actor('org'));
        $operations->run(new DrawRequest($draw->id, self::people('Ana', 'ana', 'ANA', 'Ána'), self::actor('org')));
        self::assertNotNull($this->store->findAssignment($draw->id, 1, new ParticipantRef('Ana')));
        self::assertNotNull($this->store->findAssignment($draw->id, 1, new ParticipantRef('ana')));
        self::assertNull($this->store->findAssignment($draw->id, 1, new ParticipantRef('aNa')));
        self::assertNotSame($operations->revealOwn($draw->id, self::actor('Ana'))->recipient->value, 'Ana');
    }

    #[Test]
    public function lookAlikeRowsWrittenBehindTheBundlesBackNeverMatch(): void
    {
        // QDA-6: rows with a trailing space or another case (as a loose PAD SPACE / _ci collation would match them).
        $this->gate->grants['bob'] = ['reveal'];
        $operations                = $this->operations();
        $draw                      = $operations->configure(self::plan(), self::actor('org'));
        $operations->run(new DrawRequest($draw->id, self::people('Bob', 'carol', 'dan'), self::actor('org'), idempotencyKey: new IdempotencyKey('Key-1')));
        $this->connection->insert('nowo_draw_assignment', ['draw_id' => $draw->id->value, 'version' => 1, 'giver_ref' => 'bob ', 'recipient_ref' => 'zed']);
        $this->connection->insert('nowo_draw', ['id' => '00000000-0000-7000-8000-0000000100aa', 'scope_kind' => 'plan', 'scope_id' => 'plan-1 ', 'scope_slot' => '', 'mode' => 'derangement', 'current_version' => 0, 'row_version' => 1, 'created_by' => 'org', 'created_at' => '2026-12-01 09:00:00', 'updated_at' => '2026-12-01 09:00:00']);

        self::assertNull($this->store->findAssignment($draw->id, 1, new ParticipantRef('bob')));
        self::assertNull($this->store->findAssignment($draw->id, 1, new ParticipantRef('BOB')));
        self::assertNotNull($this->store->findAssignment($draw->id, 1, new ParticipantRef('Bob')));
        self::assertCount(1, $this->store->findByScope(self::plan()));
        self::assertNull($this->store->findVersionByIdempotencyKey($draw->id, 'key-1'));
        self::assertNotNull($this->store->findVersionByIdempotencyKey($draw->id, 'Key-1'));
        self::assertSame([], $operations->exportParticipantData(new ParticipantRef('bob'))->assignments);
        try {
            $operations->revealOwn($draw->id, self::actor('bob'));
            self::fail('A look-alike row was revealed.');
        } catch (NoAssignmentException) {
            self::addToAssertionCount(1);
        }
        self::assertSame(0, $operations->forgetParticipant(new ParticipantRef('bob'), self::actor('dpo')));
        self::assertNotNull($this->store->findAssignment($draw->id, 1, new ParticipantRef('Bob')), 'Bob was not erased');
    }

    #[Test]
    public function revealsAreMarkedOnce(): void
    {
        $operations = $this->operations();
        $draw       = $operations->configure(self::plan(), self::actor('org'));
        $operations->run(new DrawRequest($draw->id, self::people('a', 'b'), self::actor('org')));
        $at = new DateTimeImmutable('2026-12-02 10:00:00');
        self::assertTrue($this->store->markRevealed($draw->id, 1, new ParticipantRef('a'), $at));
        self::assertFalse($this->store->markRevealed($draw->id, 1, new ParticipantRef('a'), $at->modify('+1 hour')));
        self::assertSame(1, $this->store->countRevealed($draw->id, 1));
        self::assertSame('2026-12-02 10:00:00', $this->store->findAssignment($draw->id, 1, new ParticipantRef('a'))?->revealedAt?->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function theReadOnlyMappingReadsWhatTheStoreWrote(): void
    {
        $operations = $this->operations();
        $draw       = $operations->configure(self::plan(), self::actor('org'), new Money(1999, 'EUR'), new ExchangeDate('2026-12-24'));
        $operations->run(new DrawRequest($draw->id, self::people('a', 'b'), self::actor('org')));
        foreach (['xml', 'attribute'] as $mapping) {
            $manager = TestDatabase::entityManager($this->connection, $mapping);
            $row     = $manager->find(DrawRow::class, $draw->id->value);
            self::assertInstanceOf(DrawRow::class, $row);
            self::assertSame(['plan', 'plan-1', '', 1, '2026-12-24'], [$row->scopeKind, $row->scopeId, $row->scopeSlot, $row->currentVersion, $row->exchangeDate?->format('Y-m-d')]);
            self::assertSame(1999, (int) $row->budgetMinor);
            $version = $manager->getRepository(DrawVersionRow::class)->findOneBy(['drawId' => $draw->id->value]);
            self::assertInstanceOf(DrawVersionRow::class, $version);
            self::assertSame(['current', 2, 'rejection', true], [$version->status, $version->participantCount, $version->algorithm, $version->inferable]);
            self::assertCount(2, $manager->getRepository(DrawAssignmentRow::class)->findBy(['drawId' => $draw->id->value]));
            $manager->close();
        }
        $at = new DateTimeImmutable();
        self::assertSame('x', (new DrawAssignmentRow('d', 1, 'g', 'x', null))->recipientRef);
        self::assertSame('k', (new DrawVersionRow('d', 1, 2, 'p', 'e', 'derangement', 'rejection', 1, false, 'current', 'org', $at, null, 'k'))->idempotencyKey);
        self::assertSame('', (new DrawRow('d', 'plan', 'p', '', 'derangement', null, null, null, 0, 1, 'org', $at, $at))->scopeSlot);
    }

    #[Test]
    public function anOversizedStoredRecipientIsRefused(): void
    {
        $operations = $this->operations();
        $draw       = $operations->configure(self::plan(), self::actor('org'));
        $version    = new DrawVersion($draw->id, 1, 2, 'p', 'e', DrawMode::Derangement, DrawAlgorithm::Rejection, 1, false, DrawVersionStatus::Current, self::actor('org'), new DateTimeImmutable());
        $this->expectException(LengthException::class);
        $this->store->storeVersion($version, [[new ParticipantRef('a'), str_repeat('x', 256)], [new ParticipantRef('b'), 'a']]);
    }

    #[Test]
    public function theAttributeMappingAndAnotherPrefixGiveTheSameSchema(): void
    {
        $connection = TestDatabase::fresh('attribute', 'acme_');
        $found      = TestDatabase::tableNames($connection);
        foreach (['acme_draw', 'acme_draw_version', 'acme_draw_assignment'] as $table) {
            self::assertContains($table, $found);
        }
        $connection->close();
    }
}
