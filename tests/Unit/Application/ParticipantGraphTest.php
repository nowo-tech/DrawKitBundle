<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Tests\Unit\Application;

use LogicException;
use Nowo\DrawKitBundle\Application\Digests;
use Nowo\DrawKitBundle\Application\ParticipantGraph;
use Nowo\DrawKitBundle\Domain\Draw\ExclusionSet;
use Nowo\DrawKitBundle\Domain\Exception\InvalidParticipantsException;
use Nowo\DrawKitBundle\Domain\Model\ParticipantRef;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function hash;

final class ParticipantGraphTest extends TestCase
{
    #[Test]
    public function participantsAreSortedByBytesSoTheInputOrderNeverMatters(): void
    {
        $graph = ParticipantGraph::build([new ParticipantRef('carol'), new ParticipantRef('Bob'), new ParticipantRef('alice')], ExclusionSet::none());
        self::assertSame(['Bob', 'alice', 'carol'], [$graph->participants[0]->value, $graph->participants[1]->value, $graph->participants[2]->value]);
        self::assertSame(3, $graph->size);
        self::assertFalse($graph->hasExclusions());
        self::assertFalse($graph->allowed(1, 1));
        self::assertTrue($graph->allowed(0, 1));
        try {
            Digests::key('');
            self::fail('An empty secret was accepted.');
        } catch (LogicException) {
            self::addToAssertionCount(1);
        }
        $key = Digests::key('host-secret');
        self::assertSame(hash_hmac('sha256', 'nowo_draw_kit|digest|v1', 'host-secret'), $key);
        self::assertSame(hash_hmac('sha256', "Bob\nalice\ncarol", $key), $graph->participantsDigest($key));
        self::assertSame(hash_hmac('sha256', '', $key), $graph->exclusionsDigest($key));
        self::assertNotSame(hash('sha256', "Bob\nalice\ncarol"), $graph->participantsDigest($key), 'keyed, not a plain hash (QDA-3)');
        self::assertNotSame($graph->participantsDigest($key), $graph->participantsDigest(Digests::key('other-secret')));
        $same = ParticipantGraph::build([new ParticipantRef('alice'), new ParticipantRef('carol'), new ParticipantRef('Bob')], ExclusionSet::none());
        self::assertSame($graph->participantsDigest($key), $same->participantsDigest($key));
        self::assertSame(2, $graph->minimumOptions());
    }

    #[Test]
    public function exclusionsAreDirected(): void
    {
        $a     = new ParticipantRef('a');
        $b     = new ParticipantRef('b');
        $graph = ParticipantGraph::build([$a, $b, new ParticipantRef('c')], ExclusionSet::none()->with($a, $b));
        self::assertTrue($graph->hasExclusions());
        self::assertFalse($graph->allowed(0, 1));
        self::assertTrue($graph->allowed(1, 0));
        self::assertSame(hash_hmac('sha256', "a\nb", 'k'), $graph->exclusionsDigest('k'));
        self::assertSame(1, $graph->minimumOptions(), 'a has one recipient left, b one giver');
    }

    #[Test]
    public function duplicatesAreRefused(): void
    {
        $this->expectException(InvalidParticipantsException::class);
        $this->expectExceptionMessage('Participants must be unique.');
        ParticipantGraph::build([new ParticipantRef('a'), new ParticipantRef('b'), new ParticipantRef('a')], ExclusionSet::none());
    }

    #[Test]
    public function exclusionsMustNameParticipants(): void
    {
        $this->expectExceptionMessage('An exclusion names someone who is not a participant.');
        ParticipantGraph::build([new ParticipantRef('a'), new ParticipantRef('b')], ExclusionSet::none()->with(new ParticipantRef('a'), new ParticipantRef('z')));
    }

    #[Test]
    public function selfExclusionsAreRefused(): void
    {
        $this->expectExceptionMessage('A participant cannot be excluded from themself.');
        ParticipantGraph::build([new ParticipantRef('a'), new ParticipantRef('b')], ExclusionSet::none()->with(new ParticipantRef('a'), new ParticipantRef('a')));
    }
}
