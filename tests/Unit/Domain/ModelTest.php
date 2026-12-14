<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Nowo\DrawKitBundle\Domain\Audit\DrawAuditRecord;
use Nowo\DrawKitBundle\Domain\Draw\Draw;
use Nowo\DrawKitBundle\Domain\Draw\DrawAction;
use Nowo\DrawKitBundle\Domain\Draw\DrawAlgorithm;
use Nowo\DrawKitBundle\Domain\Draw\DrawMode;
use Nowo\DrawKitBundle\Domain\Draw\DrawRequest;
use Nowo\DrawKitBundle\Domain\Draw\DrawResult;
use Nowo\DrawKitBundle\Domain\Draw\DrawVersion;
use Nowo\DrawKitBundle\Domain\Draw\DrawVersionStatus;
use Nowo\DrawKitBundle\Domain\Draw\ExclusionSet;
use Nowo\DrawKitBundle\Domain\Model\ActorRef;
use Nowo\DrawKitBundle\Domain\Model\DrawId;
use Nowo\DrawKitBundle\Domain\Model\DrawScope;
use Nowo\DrawKitBundle\Domain\Model\ExchangeDate;
use Nowo\DrawKitBundle\Domain\Model\Money;
use Nowo\DrawKitBundle\Domain\Model\ParticipantRef;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ModelTest extends TestCase
{
    private const ID = '0193b8a0-0000-7000-8000-000000000001';

    #[Test]
    public function actionsMapToVoterAttributes(): void
    {
        self::assertSame('DRAW_VIEW_STATUS', DrawAction::ViewStatus->attribute());
        foreach (DrawAction::cases() as $action) {
            self::assertSame($action, DrawAction::fromAttribute($action->attribute()));
        }
        self::assertNull(DrawAction::fromAttribute('DRAW_UNKNOWN'));
    }

    #[Test]
    public function drawSnapshots(): void
    {
        $at   = new DateTimeImmutable('2026-12-01 10:00:00');
        $draw = new Draw(new DrawId(self::ID), new DrawScope('plan', 'p1'), DrawMode::Derangement, null, null, 0, 1, new ActorRef('org'), $at, $at);
        self::assertFalse($draw->isDrawn());
        self::assertSame(self::ID, $draw->subject()->drawId?->value);
        self::assertSame('plan:p1', (string) $draw->subject()->scope);

        $later   = new DateTimeImmutable('2026-12-02 10:00:00');
        $updated = $draw->withMetadata(DrawMode::SingleCycle, new Money(2000, 'EUR'), new ExchangeDate('2026-12-24'), $later);
        self::assertSame(DrawMode::SingleCycle, $updated->mode);
        self::assertSame(2, $updated->rowVersion);
        self::assertSame($later, $updated->updatedAt);
        self::assertSame($at, $updated->createdAt);
    }

    #[Test]
    public function exclusionSetsCollapseDuplicatesAndAddBothDirections(): void
    {
        $a   = new ParticipantRef('a');
        $b   = new ParticipantRef('b');
        $set = ExclusionSet::none()->symmetric($a, $b)->with($a, $b);
        self::assertCount(2, $set);
        self::assertSame('b', $set->exclusions[0]->forbiddenRecipient->value);
        self::assertSame('a', $set->exclusions[1]->forbiddenRecipient->value);
    }

    #[Test]
    public function requestsResultsAndVersions(): void
    {
        $request = new DrawRequest(new DrawId(self::ID), (static function () {
            yield new ParticipantRef('a');
            yield new ParticipantRef('b');
        })(), new ActorRef('org'));
        self::assertCount(2, $request->participants);
        self::assertSame(0, $request->expectedVersion);
        self::assertFalse($request->confirmRedraw);
        self::assertCount(0, $request->exclusions);
        self::assertNull($request->idempotencyKey);

        $result = new DrawResult(3, 5, false, DrawAlgorithm::Rejection, 2);
        self::assertSame('"draw-' . self::ID . '-v3"', $result->etag(self::ID));
        self::assertFalse($result->replayed);

        $version = new DrawVersion(new DrawId(self::ID), 1, 3, 'p', 'e', DrawMode::Derangement, DrawAlgorithm::Rejection, 1, true, DrawVersionStatus::Current, new ActorRef('org'), new DateTimeImmutable());
        self::assertTrue($version->isInferable());
        self::assertTrue((new ActorRef('org'))->equals(new ActorRef('org')));
        self::assertFalse((new ActorRef('org'))->equals(new ActorRef('Org')));
        self::assertNull($version->supersededAt);
    }

    #[Test]
    public function auditRecordsAreFlat(): void
    {
        $record = new DrawAuditRecord('run', new ActorRef('org'), new DrawScope('plan', 'p1'), new DrawId(self::ID), ['version' => 1]);
        self::assertSame(['action' => 'run', 'actor' => 'org', 'scope_kind' => 'plan', 'scope_id' => 'p1', 'draw_id' => self::ID, 'version' => 1], $record->toArray());
        self::assertSame(['action' => 'purge', 'actor' => 'system', 'scope_kind' => null, 'scope_id' => null, 'draw_id' => null], (new DrawAuditRecord('purge', ActorRef::system()))->toArray());
    }
}
