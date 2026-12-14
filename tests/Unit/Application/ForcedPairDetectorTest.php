<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Tests\Unit\Application;

use Nowo\DrawKitBundle\Application\ExactCycleSampler;
use Nowo\DrawKitBundle\Application\FeasibilityChecker;
use Nowo\DrawKitBundle\Application\ForcedPairDetector;
use Nowo\DrawKitBundle\Application\ParticipantGraph;
use Nowo\DrawKitBundle\Domain\Draw\DrawMode;
use Nowo\DrawKitBundle\Testing\SeededRandomSource;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function count;
use function sprintf;

/**
 * Forced pairs (QDA-1): a pair in every valid assignment is deducible by everybody who knows the exclusions. The
 * detector is checked against brute force over every assignment of random small graphs, in both modes.
 */
final class ForcedPairDetectorTest extends TestCase
{
    #[Test]
    public function theAuditCaseIsForcedAndAnOpenGroupIsNot(): void
    {
        $detector = new ForcedPairDetector();
        // b (1) gives to the same person in all four valid derangements, although everybody keeps two options.
        $forced = GraphFactory::graph(5, [[1, 4], [2, 1], [2, 4], [4, 1], [4, 2]]);
        self::assertSame(2, $forced->minimumOptions());
        self::assertTrue($detector->hasForcedPair($forced, DrawMode::Derangement, 14));
        self::assertFalse($detector->hasForcedPair(GraphFactory::graph(5), DrawMode::Derangement, 14));
        self::assertFalse($detector->hasForcedPair(GraphFactory::graph(120, GraphFactory::couples(120)), DrawMode::Derangement, 14), 'large groups: O(n²), no DP');
        self::assertFalse($detector->hasForcedPair(GraphFactory::graph(2, [[0, 1]]), DrawMode::Derangement, 14), 'no valid assignment: nothing forced');
        self::assertTrue($detector->hasForcedPair(GraphFactory::graph(2), DrawMode::SingleCycle, 14), 'two people: one assignment');
    }

    #[Test]
    public function aPairForcedOnlyAmongCyclesIsFoundUpToTheCap(): void
    {
        $detector = new ForcedPairDetector();
        $found    = false;
        $random   = new SeededRandomSource(11);
        for ($round = 0; $round < 400 && !$found; ++$round) {
            $graph = self::randomGraph(5, $random);
            if (count(self::assignments($graph, DrawMode::SingleCycle)) > 1 && self::bruteForced($graph, DrawMode::SingleCycle) && !self::bruteForced($graph, DrawMode::Derangement)) {
                $found = true;
                self::assertTrue($detector->hasForcedPair($graph, DrawMode::SingleCycle, 14));
                self::assertFalse($detector->hasForcedPair($graph, DrawMode::SingleCycle, 4), 'above the cap only the matching test runs');
                self::assertFalse($detector->hasForcedPair($graph, DrawMode::Derangement, 14));
            }
        }
        self::assertTrue($found, 'a graph whose cycles force a pair that its derangements do not');
    }

    #[Test]
    public function theDetectorAgreesWithBruteForce(): void
    {
        $detector = new ForcedPairDetector();
        $random   = new SeededRandomSource(7);
        $checked  = [true => 0, false => 0];
        for ($round = 0; $round < 300; ++$round) {
            $n     = 3 + $random->int(0, 3);
            $graph = self::randomGraph($n, $random);
            foreach ([DrawMode::Derangement, DrawMode::SingleCycle] as $mode) {
                $expected = self::bruteForced($graph, $mode);
                self::assertSame($expected, $detector->hasForcedPair($graph, $mode, 14), sprintf('n=%d %s round %d', $n, $mode->value, $round));
                ++$checked[$expected];
            }
        }
        self::assertGreaterThan(20, $checked[true]);
        self::assertGreaterThan(20, $checked[false]);
    }

    #[Test]
    public function theCycleTableAndTheMatchingAgreeOnEmptyCases(): void
    {
        self::assertFalse((new ExactCycleSampler())->hasForcedPair(GraphFactory::graph(3, [[0, 1], [0, 2]])), 'no cycle');
        self::assertNull((new FeasibilityChecker())->perfectMatching(GraphFactory::graph(1)));
        self::assertNull((new FeasibilityChecker())->perfectMatching(GraphFactory::graph(3, [[0, 1], [0, 2]])));
        self::assertSame([1, 0], (new FeasibilityChecker())->perfectMatching(GraphFactory::graph(2)));
    }

    /**
     * A random graph: each pair excluded with probability 2/5.
     */
    private static function randomGraph(int $n, SeededRandomSource $random): ParticipantGraph
    {
        $forbidden = [];
        for ($giver = 0; $giver < $n; ++$giver) {
            for ($recipient = 0; $recipient < $n; ++$recipient) {
                if ($giver !== $recipient && $random->int(0, 4) < 2) {
                    $forbidden[] = [$giver, $recipient];
                }
            }
        }

        return GraphFactory::graph($n, $forbidden);
    }

    /**
     * Whether a giver has one recipient across every valid assignment (false when there is none).
     */
    private static function bruteForced(ParticipantGraph $graph, DrawMode $mode): bool
    {
        $all = self::assignments($graph, $mode);
        if ($all === []) {
            return false;
        }
        for ($giver = 0; $giver < $graph->size; ++$giver) {
            $seen = [];
            foreach ($all as $assignment) {
                $seen[$assignment[$giver]] = true;
            }
            if (count($seen) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Every valid assignment of the mode, by brute force over the permutations.
     *
     * @return list<list<int>>
     */
    private static function assignments(ParticipantGraph $graph, DrawMode $mode): array
    {
        $found = [];
        foreach (self::permutations($graph->size) as $permutation) {
            $valid = true;
            foreach ($permutation as $giver => $recipient) {
                $valid = $valid && $graph->allowed($giver, $recipient);
            }
            if ($valid && ($mode === DrawMode::Derangement || self::isOneCycle($permutation))) {
                $found[] = $permutation;
            }
        }

        return $found;
    }

    /**
     * @param list<int> $permutation
     */
    private static function isOneCycle(array $permutation): bool
    {
        $length = 1;
        for ($at = $permutation[0]; $at !== 0; $at = $permutation[$at] ?? 0) {
            ++$length;
        }

        return $length === count($permutation);
    }

    /**
     * @return list<list<int>>
     */
    private static function permutations(int $n): array
    {
        if ($n === 0) {
            return [[]];
        }
        $result = [];
        foreach (self::permutations($n - 1) as $shorter) {
            for ($position = 0; $position < $n; ++$position) {
                $longer = $shorter;
                array_splice($longer, $position, 0, [$n - 1]);
                $result[] = $longer;
            }
        }

        return $result;
    }
}
