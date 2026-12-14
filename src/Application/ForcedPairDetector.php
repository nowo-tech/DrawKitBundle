<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Application;

use Nowo\DrawKitBundle\Domain\Draw\DrawMode;

use function array_fill;
use function array_pop;
use function count;
use function min;

/**
 * Finds a **forced pair**: a giver → recipient pair present in every valid assignment, which every participant who
 * knows the exclusions can deduce (QDA-1). Such a draw is reported `inferable`.
 *
 * Derangement mode, any size: the valid assignments are exactly the perfect matchings of the allowed graph. Take one
 * matching M and orient the graph (giver → recipient for the other allowed pairs, recipient → giver for M's pairs); a
 * pair of M lies in another matching iff it is on an alternating cycle, i.e. iff its two ends share a strongly
 * connected component (Tarjan, O(n²)). A pair of M whose ends do not is forced.
 *
 * Single-cycle mode: up to the exact cycle cap the cycle counts decide exactly
 * ({@see ExactCycleSampler::hasForcedPair()}). Above it the matching test runs: every valid cycle is a perfect
 * matching, so a pair forced among matchings is forced among cycles too (a pair forced among cycles only is not seen
 * there; documented). Stateless.
 */
final class ForcedPairDetector
{
    /**
     * Builds the detector.
     */
    public function __construct(
        private readonly FeasibilityChecker $feasibility = new FeasibilityChecker(),
        private readonly ExactCycleSampler $cycles = new ExactCycleSampler(),
    ) {
    }

    /**
     * Whether some pair is in every valid assignment of the mode (false when none exists at all).
     */
    public function hasForcedPair(ParticipantGraph $graph, DrawMode $mode, int $exactCycleMax): bool
    {
        if ($mode === DrawMode::SingleCycle && $graph->size <= $exactCycleMax) {
            return $this->cycles->hasForcedPair($graph);
        }
        $matching = $this->feasibility->perfectMatching($graph);

        return $matching !== null && $this->forcedInMatchings($graph, $matching);
    }

    /**
     * Whether a pair of `$matching` is in every perfect matching.
     *
     * @param array<int, int> $matching `recipients[giver]`
     */
    private function forcedInMatchings(ParticipantGraph $graph, array $matching): bool
    {
        $n = $graph->size;
        // Vertices: givers 0…n-1, recipients n…2n-1.
        $edges = array_fill(0, 2 * $n, []);
        for ($giver = 0; $giver < $n; ++$giver) {
            for ($recipient = 0; $recipient < $n; ++$recipient) {
                if ($matching[$giver] === $recipient) {
                    $edges[$n + $recipient][] = $giver;
                } elseif ($graph->allowed($giver, $recipient)) {
                    $edges[$giver][] = $n + $recipient;
                }
            }
        }
        $component = $this->components($edges);
        foreach ($matching as $giver => $recipient) {
            if ($component[$giver] !== $component[$n + $recipient]) {
                return true;
            }
        }

        return false;
    }

    /**
     * Strongly connected component of every vertex (Tarjan, iterative: no recursion depth limit).
     *
     * @param array<int, list<int>> $edges
     *
     * @return array<int, int>
     */
    private function components(array $edges): array
    {
        $count   = count($edges);
        $index   = array_fill(0, $count, -1);
        $low     = array_fill(0, $count, 0);
        $onStack = array_fill(0, $count, false);
        /** @var array<int, int> $component */
        $component = array_fill(0, $count, -1);
        /** @var list<int> $stack */
        $stack = [];
        $next  = 0;
        $found = 0;
        for ($root = 0; $root < $count; ++$root) {
            if ($index[$root] !== -1) {
                continue;
            }
            /** @var list<array{int, int}> $frames vertex, position in its edge list */
            $frames         = [[$root, 0]];
            $index[$root]   = $low[$root] = $next++;
            $stack[]        = $root;
            $onStack[$root] = true;
            while ($frames !== []) {
                $top               = count($frames) - 1;
                [$vertex, $cursor] = $frames[$top];
                if ($cursor < count($edges[$vertex])) {
                    $frames[$top][1] = $cursor + 1;
                    $to              = $edges[$vertex][$cursor];
                    if ($index[$to] === -1) {
                        $index[$to]   = $low[$to] = $next++;
                        $stack[]      = $to;
                        $onStack[$to] = true;
                        $frames[]     = [$to, 0];
                    } elseif ($onStack[$to]) {
                        $low[$vertex] = min($low[$vertex], $index[$to]);
                    }

                    continue;
                }
                array_pop($frames);
                if ($frames !== []) {
                    $parent       = $frames[count($frames) - 1][0];
                    $low[$parent] = min($low[$parent], $low[$vertex]);
                }
                if ($low[$vertex] === $index[$vertex]) {
                    do {
                        $member             = (int) array_pop($stack);
                        $onStack[$member]   = false;
                        $component[$member] = $found;
                    } while ($member !== $vertex);
                    ++$found;
                }
            }
        }

        return $component;
    }
}
