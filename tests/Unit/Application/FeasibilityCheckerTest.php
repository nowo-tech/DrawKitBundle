<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Tests\Unit\Application;

use Nowo\DrawKitBundle\Application\ExactDerangementSampler;
use Nowo\DrawKitBundle\Application\FeasibilityChecker;
use Nowo\DrawKitBundle\Testing\SeededRandomSource;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class FeasibilityCheckerTest extends TestCase
{
    #[Test]
    public function withoutExclusionsTwoOrMoreAreAlwaysFeasible(): void
    {
        $checker = new FeasibilityChecker();
        self::assertTrue($checker->hasPerfectMatching(GraphFactory::graph(2)));
        self::assertTrue($checker->hasPerfectMatching(GraphFactory::graph(500)));
        self::assertFalse($checker->hasPerfectMatching(GraphFactory::graph(1)));
    }

    #[Test]
    public function hallViolationsAreFound(): void
    {
        $checker = new FeasibilityChecker();
        // One person excluded from everyone else.
        self::assertFalse($checker->hasPerfectMatching(GraphFactory::graph(4, [[0, 1], [0, 2], [0, 3]])));
        // Nobody may give to p0.
        self::assertFalse($checker->hasPerfectMatching(GraphFactory::graph(4, [[1, 0], [2, 0], [3, 0]])));
        // Two people allowed only the same single recipient.
        self::assertFalse($checker->hasPerfectMatching(GraphFactory::graph(4, [[0, 1], [0, 3], [1, 0], [1, 3]])));
        // Couples in a group of 3: p0 and p1 can only give to p2.
        self::assertFalse($checker->hasPerfectMatching(GraphFactory::graph(3, [[0, 1], [1, 0]])));
    }

    #[Test]
    public function tightButFeasibleConfigurationsAreAccepted(): void
    {
        $checker = new FeasibilityChecker();
        // Only one valid assignment: a 4-cycle.
        $graph = GraphFactory::graph(4, [[0, 2], [0, 3], [1, 0], [1, 3], [2, 0], [2, 1], [3, 1], [3, 2]]);
        self::assertTrue($checker->hasPerfectMatching($graph));
        self::assertSame(1, (new ExactDerangementSampler())->count($graph));
        self::assertTrue($checker->hasPerfectMatching(GraphFactory::graph(10, GraphFactory::couples(10))));
    }

    #[Test]
    public function agreesWithTheExactCountOnRandomExclusionSets(): void
    {
        $checker = new FeasibilityChecker();
        $exact   = new ExactDerangementSampler();
        $random  = new SeededRandomSource(7);
        for ($round = 0; $round < 300; ++$round) {
            $n         = $random->int(2, 7);
            $forbidden = [];
            for ($k = $random->int(0, $n * 2); $k > 0; --$k) {
                $giver     = $random->int(0, $n - 1);
                $recipient = $random->int(0, $n - 1);
                if ($giver !== $recipient) {
                    $forbidden[] = [$giver, $recipient];
                }
            }
            $graph = GraphFactory::graph($n, $forbidden);
            self::assertSame($exact->count($graph) > 0, $checker->hasPerfectMatching($graph));
        }
    }
}
