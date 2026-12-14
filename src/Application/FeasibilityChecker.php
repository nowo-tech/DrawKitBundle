<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Application;

use function array_fill;
use function count;

use const PHP_INT_MAX;

/**
 * Decides whether a valid assignment exists before any random draw (contract section 6.2): one exists iff the
 * bipartite graph givers → allowed recipients has a perfect matching (Hall's theorem). Hopcroft–Karp, O(E·√n).
 * Stateless.
 */
final class FeasibilityChecker
{
    /** Marks an unmatched vertex. */
    private const FREE = -1;

    /**
     * Whether a perfect matching exists. Without exclusions it always does for n ≥ 2 (a cyclic shift).
     */
    public function hasPerfectMatching(ParticipantGraph $graph): bool
    {
        if (!$graph->hasExclusions()) {
            return $graph->size >= 2;
        }

        return $this->perfectMatching($graph) !== null;
    }

    /**
     * One perfect matching (`recipients[giver]`), or null when none exists.
     *
     * @return array<int, int>|null
     */
    public function perfectMatching(ParticipantGraph $graph): ?array
    {
        $n         = $graph->size;
        $adjacency = [];
        for ($giver = 0; $giver < $n; ++$giver) {
            $adjacency[$giver] = [];
            for ($recipient = 0; $recipient < $n; ++$recipient) {
                if ($graph->allowed($giver, $recipient)) {
                    $adjacency[$giver][] = $recipient;
                }
            }
        }
        $matchGiver     = array_fill(0, $n, self::FREE);
        $matchRecipient = array_fill(0, $n, self::FREE);
        $matched        = 0;
        while (true) {
            $layer = $this->layers($n, $adjacency, $matchGiver, $matchRecipient);
            if ($layer === null) {
                break;
            }
            for ($giver = 0; $giver < $n; ++$giver) {
                if ($matchGiver[$giver] === self::FREE && $this->augment($giver, $adjacency, $matchGiver, $matchRecipient, $layer)) {
                    ++$matched;
                }
            }
        }

        return $n >= 2 && $matched === $n ? $matchGiver : null;
    }

    /**
     * Breadth-first layering from the free givers; null when no augmenting path exists.
     *
     * @param array<int, list<int>> $adjacency
     * @param array<int, int> $matchGiver
     * @param array<int, int> $matchRecipient
     *
     * @return array<int, int>|null distance of every giver
     */
    private function layers(int $n, array $adjacency, array $matchGiver, array $matchRecipient): ?array
    {
        /** @var list<int> $queue */
        $queue = [];
        /** @var array<int, int> $distance */
        $distance = [];
        for ($giver = 0; $giver < $n; ++$giver) {
            if ($matchGiver[$giver] === self::FREE) {
                $distance[$giver] = 0;
                $queue[]          = $giver;
            } else {
                $distance[$giver] = PHP_INT_MAX;
            }
        }
        $found = false;
        for ($head = 0; $head < count($queue); ++$head) {
            $giver = $queue[$head];
            foreach ($adjacency[$giver] as $recipient) {
                $next = $matchRecipient[$recipient];
                if ($next === self::FREE) {
                    $found = true;
                } elseif ($distance[$next] === PHP_INT_MAX) {
                    $distance[$next] = $distance[$giver] + 1;
                    $queue[]         = $next;
                }
            }
        }

        return $found ? $distance : null;
    }

    /**
     * Depth-first search of an augmenting path along the layers.
     *
     * @param array<int, list<int>> $adjacency
     * @param array<int, int> $matchGiver
     * @param array<int, int> $matchRecipient
     * @param array<int, int> $distance
     */
    private function augment(int $giver, array $adjacency, array &$matchGiver, array &$matchRecipient, array &$distance): bool
    {
        foreach ($adjacency[$giver] as $recipient) {
            $next = $matchRecipient[$recipient];
            if ($next === self::FREE || ($distance[$next] === $distance[$giver] + 1 && $this->augment($next, $adjacency, $matchGiver, $matchRecipient, $distance))) {
                $matchGiver[$giver]         = $recipient;
                $matchRecipient[$recipient] = $giver;

                return true;
            }
        }
        $distance[$giver] = PHP_INT_MAX;

        return false;
    }
}
