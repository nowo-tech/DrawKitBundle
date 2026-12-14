<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Application;

use Nowo\DrawKitBundle\Domain\Port\RandomSourceInterface;

use function array_fill;

/**
 * Exact uniform sampler over every valid assignment (contract section 6.3, derangement mode): `C[mask]` counts the ways
 * to complete an assignment for givers `popcount(mask)…n−1` when `mask` is the set of recipients already used (dynamic
 * programming over subsets, O(2ⁿ·n)); then each giver in canonical order picks recipient `r` with probability
 * `C[mask ∪ r] / C[mask]`, so every valid assignment has probability exactly `1 / C[0]`. Stateless.
 */
final class ExactDerangementSampler
{
    /**
     * The number of valid assignments.
     */
    public function count(ParticipantGraph $graph): int
    {
        return $this->table($graph)[0];
    }

    /**
     * A uniform valid assignment with the count, or null when none exists.
     *
     * @return array{0: array<int, int>, 1: int}|null
     */
    public function sample(ParticipantGraph $graph, RandomSourceInterface $random): ?array
    {
        $table = $this->table($graph);
        $total = $table[0];
        if ($total === 0) {
            return null;
        }
        $n          = $graph->size;
        $mask       = 0;
        $recipients = [];
        for ($giver = 0; $giver < $n; ++$giver) {
            $pick = $random->int(0, $table[$mask] - 1);
            for ($recipient = 0; $recipient < $n; ++$recipient) {
                $bit = 1 << $recipient;
                if (($mask & $bit) !== 0 || !$graph->allowed($giver, $recipient)) {
                    continue;
                }
                $ways = $table[$mask | $bit];
                if ($pick < $ways) {
                    $recipients[] = $recipient;
                    $mask |= $bit;

                    break;
                }
                $pick -= $ways;
            }
        }

        return [$recipients, $total];
    }

    /**
     * `C[mask]` for every mask.
     *
     * @return array<int, int>
     */
    private function table(ParticipantGraph $graph): array
    {
        $n       = $graph->size;
        $full    = (1 << $n) - 1;
        $allowed = [];
        for ($giver = 0; $giver < $n; ++$giver) {
            $bits = 0;
            for ($recipient = 0; $recipient < $n; ++$recipient) {
                if ($graph->allowed($giver, $recipient)) {
                    $bits |= 1 << $recipient;
                }
            }
            $allowed[] = $bits;
        }
        $popcount = array_fill(0, $full + 1, 0);
        for ($mask = 1; $mask <= $full; ++$mask) {
            $popcount[$mask] = $popcount[$mask >> 1] + ($mask & 1);
        }
        $table        = array_fill(0, $full + 1, 0);
        $table[$full] = 1;
        for ($mask = $full - 1; $mask >= 0; --$mask) {
            $free = $allowed[$popcount[$mask]] & ~$mask;
            $ways = 0;
            while ($free !== 0) {
                $bit = $free & -$free;
                $ways += $table[$mask | $bit];
                $free ^= $bit;
            }
            $table[$mask] = $ways;
        }

        return $table;
    }
}
