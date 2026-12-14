<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\Connection;
use Nowo\DrawKitBundle\Domain\Model\DrawId;
use Nowo\DrawKitBundle\Domain\Model\DrawScope;
use Nowo\DrawKitBundle\Domain\Model\ParticipantRef;
use Nowo\DrawKitBundle\Infrastructure\Dbal\DbalDrawStore;
use Nowo\DrawKitBundle\Infrastructure\Dbal\TableNames;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * QDA-6: whatever a database with a looser collation returns (`bob ` for `Bob`, `Plan-1` for `plan-1`), the store
 * re-checks the natural keys byte for byte in PHP and never hands a look-alike row to the operations.
 */
final class LookAlikeStoreTest extends TestCase
{
    private const DRAW = '00000000-0000-7000-8000-000000000001';

    #[Test]
    public function rowsFoundByRefScopeOrKeyAreReCheckedInPhp(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchAssociative')->willReturnOnConsecutiveCalls(
            ['draw_id' => self::DRAW, 'version' => 1, 'giver_ref' => 'bob ', 'recipient_ref' => 'carol', 'revealed_at' => null],
            ['draw_id' => self::DRAW, 'number' => 1, 'participant_count' => 3, 'participants_digest' => 'p', 'exclusions_digest' => null, 'mode' => 'derangement', 'algorithm' => 'rejection', 'attempts' => 1, 'status' => 'current', 'drawn_by' => 'org', 'drawn_at' => '2026-12-01 09:00:00', 'superseded_at' => null, 'idempotency_key' => 'KEY-1', 'inferable' => 0],
        );
        $connection->method('fetchAllAssociative')->willReturn([
            ['id' => self::DRAW, 'scope_kind' => 'plan', 'scope_id' => 'Plan-1', 'mode' => 'derangement', 'budget_minor' => null, 'budget_currency' => null, 'exchange_date' => null, 'current_version' => 1, 'row_version' => 1, 'created_by' => 'org', 'created_at' => '2026-12-01 09:00:00', 'updated_at' => '2026-12-01 09:00:00'],
            ['id' => self::DRAW, 'scope_kind' => 'Plan', 'scope_id' => 'plan-1', 'mode' => 'derangement', 'budget_minor' => null, 'budget_currency' => null, 'exchange_date' => null, 'current_version' => 1, 'row_version' => 1, 'created_by' => 'org', 'created_at' => '2026-12-01 09:00:00', 'updated_at' => '2026-12-01 09:00:00'],
            ['id' => self::DRAW, 'scope_kind' => 'plan', 'scope_id' => 'plan-1 ', 'mode' => 'derangement', 'budget_minor' => null, 'budget_currency' => null, 'exchange_date' => null, 'current_version' => 1, 'row_version' => 1, 'created_by' => 'org', 'created_at' => '2026-12-01 09:00:00', 'updated_at' => '2026-12-01 09:00:00'],
        ]);
        $store = new DbalDrawStore($connection, new TableNames());

        self::assertNull($store->findAssignment(new DrawId(self::DRAW), 1, new ParticipantRef('Bob')));
        self::assertNull($store->findVersionByIdempotencyKey(new DrawId(self::DRAW), 'key-1'));
        self::assertSame([], $store->findByScope(new DrawScope('plan', 'plan-1')));
        self::assertSame(0, $store->deleteScope(new DrawScope('plan', 'plan-1')), 'nothing deleted for a look-alike scope');
    }
}
