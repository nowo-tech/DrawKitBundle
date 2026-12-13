<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Tests\Unit\Application;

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
        self::assertSame(hash('sha256', "Bob\nalice\ncarol"), $graph->participantsDigest());
        self::assertSame(hash('sha256', ''), $graph->exclusionsDigest());
        $same = ParticipantGraph::build([new ParticipantRef('alice'), new ParticipantRef('carol'), new ParticipantRef('Bob')], ExclusionSet::none());
        self::assertSame($graph->participantsDigest(), $same->participantsDigest());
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
        self::assertSame(hash('sha256', "a\nb"), $graph->exclusionsDigest());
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
