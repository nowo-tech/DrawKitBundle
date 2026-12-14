<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Tests\Integration\Database;

use DateTimeZone;
use Nowo\DrawKitBundle\Application\AssignmentSampler;
use Nowo\DrawKitBundle\Application\DrawKitSettings;
use Nowo\DrawKitBundle\Application\DrawOperations;
use Nowo\DrawKitBundle\Domain\Draw\Draw;
use Nowo\DrawKitBundle\Domain\Draw\DrawAlgorithm;
use Nowo\DrawKitBundle\Domain\Draw\DrawMode;
use Nowo\DrawKitBundle\Domain\Draw\DrawRequest;
use Nowo\DrawKitBundle\Domain\Draw\DrawResult;
use Nowo\DrawKitBundle\Domain\Draw\DrawVersion;
use Nowo\DrawKitBundle\Domain\Draw\ExclusionSet;
use Nowo\DrawKitBundle\Domain\Event\AssignmentRevealedEvent;
use Nowo\DrawKitBundle\Domain\Event\DrawConfiguredEvent;
use Nowo\DrawKitBundle\Domain\Event\DrawParticipantForgottenEvent;
use Nowo\DrawKitBundle\Domain\Event\DrawPerformedEvent;
use Nowo\DrawKitBundle\Domain\Event\DrawRedoneEvent;
use Nowo\DrawKitBundle\Domain\Exception\AccessDeniedException;
use Nowo\DrawKitBundle\Domain\Exception\DrawNotFoundException;
use Nowo\DrawKitBundle\Domain\Exception\ExclusionsTooRestrictiveException;
use Nowo\DrawKitBundle\Domain\Exception\IdempotencyKeyReusedException;
use Nowo\DrawKitBundle\Domain\Exception\InfeasibleDrawException;
use Nowo\DrawKitBundle\Domain\Exception\InvalidParticipantsException;
use Nowo\DrawKitBundle\Domain\Exception\NoAssignmentException;
use Nowo\DrawKitBundle\Domain\Exception\NotEnoughParticipantsException;
use Nowo\DrawKitBundle\Domain\Exception\RedrawNotConfirmedException;
use Nowo\DrawKitBundle\Domain\Exception\StaleDrawVersionException;
use Nowo\DrawKitBundle\Domain\Model\ActorRef;
use Nowo\DrawKitBundle\Domain\Model\DrawId;
use Nowo\DrawKitBundle\Domain\Model\DrawScope;
use Nowo\DrawKitBundle\Domain\Model\ExchangeDate;
use Nowo\DrawKitBundle\Domain\Model\IdempotencyKey;
use Nowo\DrawKitBundle\Domain\Model\Money;
use Nowo\DrawKitBundle\Domain\Model\ParticipantRef;
use Nowo\DrawKitBundle\Domain\Port\DrawScopeResolverInterface;
use Nowo\DrawKitBundle\Domain\Port\DrawStoreInterface;
use Nowo\DrawKitBundle\Infrastructure\Support\AnyScopeResolver;
use Nowo\DrawKitBundle\Infrastructure\Support\IdentityParticipantDirectory;
use Nowo\DrawKitBundle\Testing\SeededRandomSource;
use Nowo\DrawKitBundle\Tests\Fixtures\MapDirectory;
use Nowo\DrawKitBundle\Tests\Fixtures\PrefixCipher;
use Nowo\DrawKitBundle\Tests\Fixtures\RacingStore;
use Nowo\DrawKitBundle\Tests\Fixtures\SequentialIds;
use Nowo\DrawKitBundle\Tests\Fixtures\TransactionalWriteRunner;
use PHPUnit\Framework\Attributes\Test;

use function array_map;
use function array_slice;
use function count;
use function in_array;
use function json_encode;
use function serialize;
use function sort;
use function str_contains;

/**
 * The operations end to end on the database (contract sections 7, 8, 12, 13; the five-member isolation scenario).
 */
final class DrawOperationsTest extends DatabaseTestCase
{
    private const FIVE = ['ana', 'ben', 'carla', 'dani', 'eva'];

    #[Test]
    public function p08FiveMembersRevealOwnRedoInvalidatesAndForeignRevealIsBlocked(): void
    {
        $this->gate->grants += ['ana' => ['reveal', 'view_status'], 'ben' => ['reveal', 'view_status'], 'carla' => ['reveal', 'view_status'], 'dani' => ['reveal', 'view_status'], 'eva' => ['reveal', 'view_status'], 'zoe' => ['reveal']];
        $operations = $this->operations();
        $draw       = $operations->configure(self::plan(), self::actor('org'), new Money(2000, 'EUR'), new ExchangeDate('2026-12-24'));

        $result = $operations->run(new DrawRequest($draw->id, self::people(...self::FIVE), self::actor('org')));
        self::assertSame([1, 5, false, false], [$result->version, $result->participantCount, $result->inferable, $result->replayed]);

        $recipients = [];
        foreach (self::FIVE as $name) {
            $reveal = $operations->revealOwn($draw->id, self::actor($name));
            self::assertSame(1, $reveal->version);
            self::assertTrue($reveal->firstReveal);
            self::assertNotSame($name, $reveal->recipient->value, 'nobody draws themself');
            self::assertContains($reveal->recipient->value, self::FIVE);
            $recipients[] = $reveal->recipient->value;
        }
        sort($recipients);
        self::assertSame(self::FIVE, $recipients, 'unique recipients');
        self::assertFalse($operations->revealOwn($draw->id, self::actor('ana'))->firstReveal);

        try {
            $operations->revealOwn($draw->id, self::actor('zoe'));
            self::fail('A non-participant revealed.');
        } catch (NoAssignmentException) {
            self::addToAssertionCount(1);
        }
        $this->gate->grants['system'] = ['reveal'];
        try {
            $operations->revealOwn($draw->id, ActorRef::system());
            self::fail('The system actor revealed.');
        } catch (NoAssignmentException) {
            self::addToAssertionCount(1);
        }
        try {
            $operations->revealOwn($draw->id, self::actor('mallory'));
            self::fail('A stranger passed the gate.');
        } catch (AccessDeniedException) {
            self::addToAssertionCount(1);
        }

        try {
            $operations->run(new DrawRequest($draw->id, self::people(...self::FIVE), self::actor('org'), 1));
            self::fail('Redo without confirmation.');
        } catch (RedrawNotConfirmedException) {
            self::addToAssertionCount(1);
        }
        try {
            $operations->run(new DrawRequest($draw->id, self::people(...self::FIVE), self::actor('org'), 0, true));
            self::fail('Stale redo.');
        } catch (StaleDrawVersionException) {
            self::addToAssertionCount(1);
        }

        $redo = $operations->run(new DrawRequest($draw->id, self::people(...self::FIVE), self::actor('org'), 1, true));
        self::assertSame(2, $redo->version);
        $status = $operations->status($draw->id, self::actor('ana'));
        self::assertSame([2, 5, 0, true, false], [$status->version, $status->participantCount, $status->revealedCount, $status->actorIsParticipant, $status->actorHasRevealed]);
        $again = $operations->revealOwn($draw->id, self::actor('ana'));
        self::assertSame(2, $again->version, 'the old version can no longer be revealed');
        self::assertTrue($again->firstReveal);

        self::assertCount(1, $this->events->of(DrawPerformedEvent::class));
        self::assertCount(1, $this->events->of(DrawRedoneEvent::class));
        self::assertSame(1, $this->events->of(DrawRedoneEvent::class)[0]->supersededVersion);
        self::assertSame(['configure', 'run', 'redo'], $this->audit->actions());
        self::assertSame(1, $this->audit->records[2]->context['superseded_version']);
    }

    #[Test]
    public function eventsAuditAndLogsNeverCarryAPair(): void
    {
        $this->gate->grants += ['ana' => ['reveal'], 'ben' => ['reveal'], 'carla' => ['reveal']];
        $operations = $this->operations();
        $draw       = $operations->configure(self::plan(), self::actor('org'));
        $operations->run(new DrawRequest($draw->id, self::people('ana', 'ben', 'carla', 'dani'), self::actor('org')));
        $reveal = $operations->revealOwn($draw->id, self::actor('ana'));

        $recipient = $reveal->recipient->value;
        foreach ($this->events->events as $event) {
            if ($event instanceof AssignmentRevealedEvent) {
                self::assertSame('ana', $event->giver->value);
                self::assertSame(1, $event->version);
                self::assertTrue($event->firstReveal);
                self::assertSame($draw->id->value, $event->drawId->value);
                continue;
            }
            self::assertFalse(str_contains(serialize($event), '"' . $recipient . '"'), $event::class . ' carries a participant');
        }
        foreach ($this->audit->records as $record) {
            self::assertFalse(str_contains((string) json_encode($record->toArray()), $recipient));
        }
        self::assertCount(1, $this->logger->records);
        self::assertSame(['draw_id' => $draw->id->value, 'version' => 1, 'first' => true], $this->logger->records[0]['context']);
    }

    #[Test]
    public function configureCreatesOneDrawPerScopeAndUpdatesItsMetadata(): void
    {
        $operations = $this->operations();
        $draw       = $operations->configure(self::plan(), self::actor('org'), new Money(1500, 'EUR'), new ExchangeDate('2026-12-24'));
        self::assertSame([0, 1, DrawMode::Derangement], [$draw->currentVersion, $draw->rowVersion, $draw->mode]);
        self::assertSame('2026-12-01 10:00:00.000000', $draw->createdAt->format('Y-m-d H:i:s.u'));

        $again = $operations->configure(self::plan(), self::actor('org'), null, null, DrawMode::SingleCycle);
        self::assertTrue($again->id->equals($draw->id));
        self::assertSame([2, DrawMode::SingleCycle, null, null], [$again->rowVersion, $again->mode, $again->budget, $again->date]);
        $stored = $this->store->find($draw->id);
        self::assertInstanceOf(Draw::class, $stored);
        self::assertSame(DrawMode::SingleCycle, $stored->mode);
        self::assertNull($stored->budget);

        $byId = $operations->configure(self::plan(), self::actor('org'), new Money(10, 'USD'), null, null, $draw->id);
        self::assertSame(DrawMode::SingleCycle, $byId->mode, 'a null mode keeps the mode');
        self::assertSame('USD', $this->store->find($draw->id)?->budget?->currency);

        $events = $this->events->of(DrawConfiguredEvent::class);
        self::assertSame([true, false, false], array_map(static fn (DrawConfiguredEvent $event): bool => $event->created, $events));
        self::assertSame(['configure', 'configure', 'configure'], $this->audit->actions());
    }

    #[Test]
    public function severalDrawsPerScopeWhenOnePerScopeIsOff(): void
    {
        $operations = $this->operations(new DrawKitSettings(onePerScope: false, defaultMode: DrawMode::SingleCycle));
        $first      = $operations->configure(self::plan(), self::actor('org'));
        $second     = $operations->configure(self::plan(), self::actor('org'));
        self::assertFalse($first->id->equals($second->id));
        self::assertSame(DrawMode::SingleCycle, $first->mode);
        self::assertCount(2, $this->store->findByScope(self::plan()));
    }

    #[Test]
    public function configureRefusesUnknownScopesForeignIdsAndUngrantedActors(): void
    {
        $operations = $this->operations();
        $draw       = $operations->configure(self::plan(), self::actor('org'));
        try {
            $operations->configure(self::plan('plan-2'), self::actor('org'), null, null, null, $draw->id);
            self::fail('Configured a draw of another scope.');
        } catch (DrawNotFoundException) {
            self::addToAssertionCount(1);
        }
        try {
            $operations->configure(self::plan(), self::actor('org'), null, null, null, new DrawId('0193b8a0-0000-7000-8000-00000000ffff'));
            self::fail('Configured a missing draw.');
        } catch (DrawNotFoundException) {
            self::addToAssertionCount(1);
        }
        try {
            $operations->configure(self::plan('plan-9'), self::actor('mallory'));
            self::fail('A stranger created a draw.');
        } catch (AccessDeniedException) {
            self::addToAssertionCount(1);
        }
        $closed = $this->operations(scopes: new class implements DrawScopeResolverInterface {
            public function exists(DrawScope $scope): bool
            {
                return false;
            }
        });
        $this->expectException(DrawNotFoundException::class);
        $closed->configure(self::plan(), self::actor('org'));
    }

    #[Test]
    public function aConcurrentCreationOfTheScopeDrawIsConfiguredInstead(): void
    {
        $operations = $this->operations();
        $winner     = $operations->configure(self::plan(), self::actor('org'));
        // The scope looked empty to this request, but the unique key refuses its insert: it configures the winner.
        $racing = $this->operationsOn(new RacingStore($this->store));
        $draw   = $racing->configure(self::plan(), self::actor('org'), new Money(5, 'EUR'));
        self::assertTrue($draw->id->equals($winner->id));
        self::assertSame(5, $draw->budget?->minor);

        $vanished = $this->operationsOn(new RacingStore($this->store, vanish: true));
        $this->expectException(DrawNotFoundException::class);
        $vanished->configure(self::plan('plan-x'), self::actor('org'));
    }

    #[Test]
    public function aDrawDeletedMeanwhileIsNotFound(): void
    {
        $operations = $this->operations();
        $draw       = $operations->configure(self::plan(), self::actor('org'));
        $racing     = $this->operationsOn(new RacingStore($this->store, lockNothing: true));
        foreach ([
            static fn (): Draw => $racing->configure(self::plan(), self::actor('org')),
            static fn (): DrawResult => $racing->run(new DrawRequest($draw->id, self::people('a', 'b'), self::actor('org'))),
        ] as $call) {
            try {
                $call();
                self::fail('Acted on a vanished draw.');
            } catch (DrawNotFoundException) {
                self::addToAssertionCount(1);
            }
        }
        $this->gate->grants['a'] = ['reveal'];
        $this->expectException(NoAssignmentException::class);
        $racing->revealOwn($draw->id, self::actor('a'));
    }

    #[Test]
    public function runValidatesTheParticipants(): void
    {
        $operations          = $this->operations(new DrawKitSettings(maxParticipants: 6, maxExclusionsPerParticipant: 2), new MapDirectory([], ['stranger']));
        [$pa, $pb, $pc, $pd] = self::people('a', 'b', 'c', 'd');
        $draw                = $operations->configure(self::plan(), self::actor('org'));
        $cases               = [
            [self::people('solo'), ExclusionSet::none(), NotEnoughParticipantsException::class],
            [self::people('a', 'b', 'c', 'd', 'e', 'f', 'g'), ExclusionSet::none(), NotEnoughParticipantsException::class],
            [self::people('a', 'b', 'a'), ExclusionSet::none(), InvalidParticipantsException::class],
            [self::people('a', 'b', 'stranger'), ExclusionSet::none(), InvalidParticipantsException::class],
            [[$pa, $pb, $pc, $pd], ExclusionSet::none()->symmetric($pa, $pb)->symmetric($pb, $pc)->symmetric($pc, $pd)->symmetric($pa, $pc)->symmetric($pa, $pd), InvalidParticipantsException::class],
            // One option left for a and b: a forced, deducible pair (QDA-1) is refused before any random draw.
            [[$pa, $pb, $pc], ExclusionSet::none()->symmetric($pa, $pb), ExclusionsTooRestrictiveException::class],
            [[$pa, $pb], ExclusionSet::none()->with($pa, $pb), InfeasibleDrawException::class],
            // Everybody keeps two options, but a, b and c can only give to d and e (Hall): no valid draw.
            [self::people('a', 'b', 'c', 'd', 'e'), ExclusionSet::none()->symmetric($pa, $pb)->symmetric($pb, $pc)->symmetric($pa, $pc), InfeasibleDrawException::class],
        ];
        foreach ($cases as [$people, $exclusions, $expected]) {
            try {
                $operations->run(new DrawRequest($draw->id, $people, self::actor('org'), exclusions: $exclusions));
                self::fail('Accepted an invalid run.');
            } catch (NotEnoughParticipantsException|InvalidParticipantsException|InfeasibleDrawException|ExclusionsTooRestrictiveException $e) {
                self::assertSame($expected, $e::class);
            }
        }
        self::assertSame(0, $this->store->find($draw->id)?->currentVersion, 'nothing written');
        self::assertSame(['configure'], $this->audit->actions());
    }

    #[Test]
    public function runAndRedoNeedTheirOwnPermission(): void
    {
        $this->gate->grants['helper'] = ['run'];
        $operations                   = $this->operations();
        $draw                         = $operations->configure(self::plan(), self::actor('org'));
        self::assertSame(1, $operations->run(new DrawRequest($draw->id, self::people('a', 'b'), self::actor('helper')))->version);
        $this->expectException(AccessDeniedException::class);
        $operations->run(new DrawRequest($draw->id, self::people('a', 'b'), self::actor('helper'), 1, true));
    }

    #[Test]
    public function idempotencyKeysReplayTheStoredResult(): void
    {
        $operations = $this->operations();
        $draw       = $operations->configure(self::plan(), self::actor('org'));
        $key        = new IdempotencyKey('req-1');
        $first      = $operations->run(new DrawRequest($draw->id, self::people('a', 'b', 'c'), self::actor('org'), idempotencyKey: $key));
        self::assertSame([1, true, false], [$first->version, $first->inferable, $first->replayed]);
        $retry = $operations->run(new DrawRequest($draw->id, self::people('c', 'b', 'a'), self::actor('org'), idempotencyKey: $key));
        self::assertSame([1, 3, true, true, DrawAlgorithm::Rejection], [$retry->version, $retry->participantCount, $retry->inferable, $retry->replayed, $retry->algorithm]);
        self::assertSame(['configure', 'run'], $this->audit->actions(), 'a replay writes and audits nothing');

        $this->expectException(IdempotencyKeyReusedException::class);
        $operations->run(new DrawRequest($draw->id, self::people('a', 'b', 'd'), self::actor('org'), idempotencyKey: $key));
    }

    #[Test]
    public function singleCycleModeDrawsOneLoop(): void
    {
        $operations = $this->operations();
        $draw       = $operations->configure(self::plan(), self::actor('org'), null, null, DrawMode::SingleCycle);
        $people     = self::people('a', 'b', 'c', 'd', 'e', 'f');
        $operations->run(new DrawRequest($draw->id, $people, self::actor('org')));
        $next = [];
        foreach ($this->store->assignments($draw->id, 1) as $row) {
            $next[$row->giver->value] = $row->storedRecipient;
        }
        $at     = 'a';
        $length = 0;
        do {
            $at = $next[$at];
            ++$length;
        } while ($at !== 'a');
        self::assertSame(6, $length);
        self::assertSame(DrawMode::SingleCycle, $this->store->findVersion($draw->id, 1)?->mode);
    }

    #[Test]
    public function exclusionsThatForceAPairAreInferableAndTheFlagIsStored(): void
    {
        $this->gate->grants['viewer'] = ['view_status'];
        $operations                   = $this->operations();
        $draw                         = $operations->configure(self::plan(), self::actor('org'));
        [$a, $b, $c, $d, $e]          = self::people('a', 'b', 'c', 'd', 'e');
        // Everybody keeps two options, yet b gives to the same person in all four valid draws (QDA-1).
        $exclusions = ExclusionSet::none()->with($b, $e)->with($c, $b)->with($c, $e)->with($e, $b)->with($e, $c);
        $key        = new IdempotencyKey('forced-1');
        $result     = $operations->run(new DrawRequest($draw->id, [$a, $b, $c, $d, $e], self::actor('org'), exclusions: $exclusions, idempotencyKey: $key));
        self::assertTrue($result->inferable);
        self::assertTrue($operations->status($draw->id, self::actor('viewer'))->inferable, 'status reads the stored flag');
        $replay = $operations->run(new DrawRequest($draw->id, [$a, $b, $c, $d, $e], self::actor('org'), exclusions: $exclusions, idempotencyKey: $key));
        self::assertSame([true, true], [$replay->replayed, $replay->inferable]);
        self::assertTrue($this->audit->records[1]->context['inferable']);

        $free = $operations->run(new DrawRequest($draw->id, [$a, $b, $c, $d, $e], self::actor('org'), 1, true));
        self::assertFalse($free->inferable);
        self::assertFalse($operations->status($draw->id, self::actor('viewer'))->inferable);
    }

    #[Test]
    public function aGiverOrARecipientWithOneOptionIsRefused(): void
    {
        $operations = $this->operations(new DrawKitSettings(maxExclusionsPerParticipant: 8));
        $draw       = $operations->configure(self::plan(), self::actor('org'));
        $people     = self::people('a', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'i', 'j');
        // The audit's PoC: eight exclusions leave a one recipient (a → b always), or b one giver.
        $giverSide     = ExclusionSet::none();
        $recipientSide = ExclusionSet::none();
        foreach (array_slice($people, 2) as $other) {
            $giverSide     = $giverSide->with($people[0], $other);
            $recipientSide = $recipientSide->with($other, $people[1]);
        }
        foreach ([$giverSide, $recipientSide] as $exclusions) {
            try {
                $operations->run(new DrawRequest($draw->id, $people, self::actor('org'), exclusions: $exclusions));
                self::fail('A forced pair was drawn.');
            } catch (ExclusionsTooRestrictiveException $e) {
                self::assertSame(['DRAW_009', 422], [$e->errorCode(), $e->httpStatus()]);
            }
        }
        self::assertSame(0, $this->store->find($draw->id)?->currentVersion);
    }

    #[Test]
    public function statusOfADrawWithoutResultAndOfAStranger(): void
    {
        $this->gate->grants['viewer'] = ['view_status'];
        $operations                   = $this->operations();
        $draw                         = $operations->configure(self::plan(), self::actor('org'), new Money(2000, 'EUR'));
        $status                       = $operations->status($draw->id, self::actor('viewer'));
        self::assertSame([0, 0, null, false, false, 0], [$status->version, $status->participantCount, $status->drawnAt, $status->inferable, $status->actorIsParticipant, $status->revealedCount]);
        self::assertSame(2000, $status->budget?->minor);

        $operations->run(new DrawRequest($draw->id, self::people('a', 'b'), self::actor('org')));
        $status = $operations->status($draw->id, self::actor('viewer'));
        self::assertSame([1, 2, true, false], [$status->version, $status->participantCount, $status->inferable, $status->actorIsParticipant]);
        self::assertSame('2026-12-01 09:00:00', $status->drawnAt?->format('Y-m-d H:i:s'), 'stored in UTC');

        $system = $operations->status($draw->id, self::actor('org'));
        self::assertFalse($system->actorIsParticipant);
        $this->expectException(DrawNotFoundException::class);
        $operations->status(new DrawId('0193b8a0-0000-7000-8000-00000000ffff'), self::actor('org'));
    }

    #[Test]
    public function viewAllIsOffByDefaultAndAuditedWhenOn(): void
    {
        $draw = $this->operations()->configure(self::plan(), self::actor('org'));
        try {
            $this->operations()->viewAll($draw->id, self::actor('org'));
            self::fail('View all while off.');
        } catch (AccessDeniedException) {
            self::addToAssertionCount(1);
        }
        $operations = $this->operations(new DrawKitSettings(organizerCanViewAll: true), cipher: new PrefixCipher());
        $empty      = $operations->viewAll($draw->id, self::actor('org'));
        self::assertSame([0, []], [$empty->version, $empty->assignments]);
        $operations->run(new DrawRequest($draw->id, self::people('a', 'b', 'c'), self::actor('org')));
        $all = $operations->viewAll($draw->id, self::actor('org'));
        self::assertSame(1, $all->version);
        self::assertCount(3, $all->assignments);
        foreach ($all->assignments as $assignment) {
            self::assertNotSame($assignment->giver->value, $assignment->recipient->value);
        }
        self::assertSame(['configure', 'view_all', 'run', 'view_all'], $this->audit->actions());
        self::assertSame(3, $this->audit->records[3]->context['assignments']);

        $this->gate->grants['ana'] = ['view_status'];
        $this->expectException(AccessDeniedException::class);
        $operations->viewAll($draw->id, self::actor('ana'));
    }

    #[Test]
    public function aCipherSealsTheStoredRecipient(): void
    {
        $this->gate->grants['a'] = ['reveal'];
        $operations              = $this->operations(cipher: new PrefixCipher());
        $draw                    = $operations->configure(self::plan(), self::actor('org'));
        $operations->run(new DrawRequest($draw->id, self::people('a', 'b', 'c'), self::actor('org')));
        foreach ($this->store->assignments($draw->id) as $row) {
            self::assertFalse(in_array($row->storedRecipient, ['a', 'b', 'c'], true));
        }
        self::assertContains($operations->revealOwn($draw->id, self::actor('a'))->recipient->value, ['b', 'c']);
    }

    #[Test]
    public function forgettingAParticipantKeepsTheDrawValid(): void
    {
        foreach ([null, new PrefixCipher()] as $cipher) {
            $this->setUp();
            $this->gate->grants += ['ana' => ['reveal'], 'ben' => ['configure']];
            $operations = $this->operations(cipher: $cipher);
            $draw       = $operations->configure(self::plan(), self::actor('ben'));
            $other      = $operations->configure(self::plan('plan-2'), self::actor('org'));
            $operations->run(new DrawRequest($draw->id, self::people('ana', 'ben', 'carla'), self::actor('org')));
            $operations->run(new DrawRequest($draw->id, self::people('ana', 'ben', 'carla'), self::actor('org'), 1, true));
            $operations->run(new DrawRequest($other->id, self::people('dani', 'eva'), self::actor('org')));
            $before = array_map(static fn (DrawVersion $version): string => $version->participantsDigest, $this->store->versions($draw->id));

            self::assertSame(1, $operations->forgetParticipant(new ParticipantRef('ben'), self::actor('dpo')));
            // QDA-2: the stored digests named ben; the participants one is recomputed, the exclusions one cleared.
            foreach ($this->store->versions($draw->id) as $position => $version) {
                self::assertNotSame($before[$position], $version->participantsDigest);
                self::assertNull($version->exclusionsDigest);
            }
            self::assertNotNull($this->store->versions($other->id)[0]->exclusionsDigest, 'other draws untouched');
            self::assertSame(0, $operations->forgetParticipant(new ParticipantRef('nobody'), self::actor('dpo')));

            $placeholders = [];
            foreach ($this->store->assignments($draw->id) as $row) {
                self::assertNotSame('ben', $row->giver->value);
                if ($row->giver->isErased()) {
                    $placeholders[$row->giver->value] = true;
                }
            }
            self::assertCount(1, $placeholders, 'one placeholder per draw, in every version');
            self::assertSame([], $this->store->drawsWithGiver(new ParticipantRef('ben')));
            self::assertStringStartsWith('erased:', (string) $this->store->find($draw->id)?->createdBy);
            self::assertTrue($operations->revealOwn($draw->id, self::actor('ana'))->recipient->value !== 'ben');
            self::assertSame(4, $this->events->of(DrawParticipantForgottenEvent::class)[0]->rows);
            $forget = $this->audit->records[5];
            self::assertSame(['forget', 1], [$forget->action, $forget->context['draws']]);
            self::assertSame(4, $forget->context['rows'], 'giver and recipient rows of both versions');
        }
    }

    #[Test]
    public function forgettingAnOrganizerReplacesTheirActorRefInEveryDraw(): void
    {
        $operations = $this->operations();
        $draw       = $operations->configure(self::plan(), self::actor('org'));
        $other      = $operations->configure(self::plan('plan-2'), self::actor('org'));
        $operations->run(new DrawRequest($draw->id, self::people('a', 'b'), self::actor('org')));
        $operations->run(new DrawRequest($other->id, self::people('c', 'd'), self::actor('org')));

        self::assertCount(2, $operations->exportParticipantData(new ParticipantRef('x'), self::actor('org'))->organized);
        self::assertSame(2, $operations->forgetActor(self::actor('org'), self::actor('dpo')));
        self::assertSame(0, $operations->forgetActor(self::actor('org'), self::actor('dpo')));
        foreach ([$draw, $other] as $one) {
            self::assertStringStartsWith('erased:', (string) $this->store->find($one->id)?->createdBy);
            self::assertStringStartsWith('erased:', $this->store->versions($one->id)[0]->drawnBy->value);
        }
        self::assertSame([], $this->store->drawsWithActor('org'));
        self::assertSame([], $operations->exportParticipantData(new ParticipantRef('org'))->organized);
        $audit = $this->audit->records[count($this->audit->records) - 1];
        self::assertSame(['forget_actor', 0], [$audit->action, $audit->context['draws']]);
        self::assertSame(['forget_actor', 2], [$this->audit->records[count($this->audit->records) - 2]->action, $this->audit->records[count($this->audit->records) - 2]->context['draws']]);
        $racing                    = $this->operationsOn(new RacingStore($this->store, lockNothing: true));
        $this->gate->grants['eve'] = ['configure'];
        $operations->configure(self::plan('plan-3'), self::actor('eve'));
        self::assertSame(0, $racing->forgetActor(self::actor('eve'), self::actor('dpo')), 'a draw deleted meanwhile is skipped');
        self::assertSame([], $this->operationsOn(new RacingStore($this->store, findNothing: true))->exportParticipantData(new ParticipantRef('eve'))->organized, 'a draw deleted meanwhile is not exported');
    }

    #[Test]
    public function forgettingSkipsADrawDeletedMeanwhile(): void
    {
        $operations = $this->operations();
        $draw       = $operations->configure(self::plan(), self::actor('org'));
        $operations->run(new DrawRequest($draw->id, self::people('a', 'b'), self::actor('org')));
        $racing = $this->operationsOn(new RacingStore($this->store, lockNothing: true));
        self::assertSame(0, $racing->forgetParticipant(new ParticipantRef('a'), self::actor('dpo')));
    }

    #[Test]
    public function forgetScopeExportAndPurge(): void
    {
        $operations = $this->operations(new DrawKitSettings(supersededDays: 30, purgeBatch: 1));
        $draw       = $operations->configure(self::plan(), self::actor('org'));
        $operations->run(new DrawRequest($draw->id, self::people('a', 'b', 'c'), self::actor('org')));
        $operations->run(new DrawRequest($draw->id, self::people('a', 'b', 'c'), self::actor('org'), 1, true));
        $operations->run(new DrawRequest($draw->id, self::people('a', 'b', 'c'), self::actor('org'), 2, true));

        $export = $operations->exportParticipantData(new ParticipantRef('a'))->assignments;
        self::assertCount(1, $export);
        self::assertSame([3, 'plan:plan-1', null], [$export[0]->version, (string) $export[0]->scope, $export[0]->revealedAt]);
        self::assertContains($export[0]->recipient->value, ['b', 'c']);
        self::assertSame([], $operations->exportParticipantData(new ParticipantRef('z'))->assignments);
        self::assertSame([], $operations->exportParticipantData(new ParticipantRef('a'))->organized);
        $organized = $operations->exportParticipantData(new ParticipantRef('org'))->organized;
        self::assertCount(1, $organized);
        self::assertSame([true, [1, 2, 3], 'plan:plan-1'], [$organized[0]->created, $organized[0]->versionsDrawn, (string) $organized[0]->scope]);
        self::assertTrue($organized[0]->drawId->equals($draw->id));
        self::assertEquals($this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'), $organized[0]->createdAt->format('Y-m-d H:i:s'));

        self::assertSame(0, $operations->purge(self::actor('system')));
        $this->clock->modify('+31 days');
        self::assertSame(2, $operations->purge(self::actor('system')));
        self::assertNull($this->store->findVersion($draw->id, 1));
        self::assertNotNull($this->store->findVersion($draw->id, 3));
        self::assertCount(3, $this->store->assignments($draw->id));

        self::assertSame(0, $operations->forgetScope(self::plan('plan-9'), self::actor('system')));
        self::assertSame(1, $operations->forgetScope(self::plan(), self::actor('system')));
        self::assertNull($this->store->find($draw->id));
        self::assertSame([], $this->store->assignments($draw->id));
        self::assertSame(['purge', 'purge', 'forget_scope', 'forget_scope'], array_slice($this->audit->actions(), -4));
    }

    /**
     * Operations on another store, everything else as {@see operations()}.
     */
    private function operationsOn(DrawStoreInterface $store): DrawOperations
    {
        $settings = new DrawKitSettings();

        return new DrawOperations(
            $store,
            new TransactionalWriteRunner($this->connection),
            new AssignmentSampler(new SeededRandomSource(1), $settings),
            $this->gate,
            new IdentityParticipantDirectory(),
            new AnyScopeResolver(),
            $this->audit,
            new SequentialIds(),
            $this->clock,
            $settings,
            digestSecret: 'draw-kit-test',
        );
    }
}
