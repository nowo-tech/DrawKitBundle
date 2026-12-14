<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Application;

use Nowo\DrawKitBundle\Domain\Port\RandomSourceInterface;

use function array_fill;
use function array_reverse;
use function count;

/**
 * Exact uniform sampler over every valid single cycle (contract section 6.3, single-cycle mode): `P[mask][v]` counts
 * the allowed paths that start at participant 0, visit exactly `mask` and end at `v` (O(2ⁿ·n²)). A directed
 * Hamiltonian cycle is one such path closed by an allowed `v → 0` edge, so the cycle is drawn backwards: the last
 * vertex `v` with weight `P[full][v]`, then each predecessor `u` with weight `P[mask][u]` among those allowed to give
 * to the vertex after it. Every valid cycle has probability exactly `1 / total`. Stateless.
 */
final class ExactCycleSampler
{
    /**
     * The number of valid single cycles.
     */
    public function count(ParticipantGraph $graph): int
    {
        return $this->total($graph, $this->table($graph));
    }

    /**
     * A uniform valid cycle as `recipients[giver]`, with the count, or null when none exists.
     *
     * @return array{0: array<int, int>, 1: int}|null
     */
    public function sample(ParticipantGraph $graph, RandomSourceInterface $random): ?array
    {
        $table = $this->table($graph);
        $total = $this->total($graph, $table);
        if ($total === 0) {
            return null;
        }
        $n     = $graph->size;
        $mask  = (1 << $n) - 1;
        $order = [];
        $next  = 0;
        while ($mask !== 1) {
            $weights = [];
            $sum     = 0;
            for ($vertex = 1; $vertex < $n; ++$vertex) {
                if (($mask & (1 << $vertex)) !== 0 && $graph->allowed($vertex, $next)) {
                    $weights[$vertex] = $table[$mask * $n + $vertex];
                    $sum += $weights[$vertex];
                }
            }
            $pick = $random->int(0, $sum - 1);
            foreach ($weights as $vertex => $weight) {
                if ($pick < $weight) {
                    $order[] = $vertex;
                    $mask &= ~(1 << $vertex);
                    $next = $vertex;

                    break;
                }
                $pick -= $weight;
            }
        }
        $order[]    = 0;
        $order      = array_reverse($order);
        $recipients = array_fill(0, $n, 0);
        $length     = count($order);
        foreach ($order as $position => $giver) {
            $recipients[$giver] = $order[($position + 1) % $length];
        }

        return [$recipients, $total];
    }

    /**
     * Whether some giver has the same recipient in every valid cycle (false when there is no cycle). `P` counts the
     * paths from participant 0, `Q[T][w]` the paths that start at `w`, visit exactly `T` (participant 0 excluded) and
     * end next to 0; the cycles using `u → w` are the sum over every `S` holding 0 and `u` but not `w` of
     * `P[S][u] · Q[complement of S][w]` (O(2ⁿ·n²)). A giver whose cycles all use one recipient is a forced pair.
     */
    public function hasForcedPair(ParticipantGraph $graph): bool
    {
        $n     = $graph->size;
        $full  = (1 << $n) - 1;
        $paths = $this->table($graph);
        if ($this->total($graph, $paths) === 0) {
            return false;
        }
        $back = array_fill(0, ($full + 1) * $n, 0);
        for ($mask = 2; $mask <= $full; $mask += 2) {
            for ($start = 1; $start < $n; ++$start) {
                $bit = 1 << $start;
                if (($mask & $bit) === 0) {
                    continue;
                }
                $rest = $mask ^ $bit;
                if ($rest === 0) {
                    $back[$mask * $n + $start] = $graph->allowed($start, 0) ? 1 : 0;

                    continue;
                }
                $ways = 0;
                for ($to = 1; $to < $n; ++$to) {
                    if (($rest & (1 << $to)) !== 0 && $graph->allowed($start, $to)) {
                        $ways += $back[$rest * $n + $to];
                    }
                }
                $back[$mask * $n + $start] = $ways;
            }
        }
        /** @var array<int, array<int, true>> $used recipients seen per giver */
        $used = [];
        for ($giver = 1; $giver < $n; ++$giver) {
            if ($graph->allowed($giver, 0) && $paths[$full * $n + $giver] > 0) {
                $used[$giver][0] = true;
            }
        }
        for ($mask = 1; $mask < $full; $mask += 2) {
            $outside = $full ^ $mask;
            for ($giver = 0; $giver < $n; ++$giver) {
                $before = $paths[$mask * $n + $giver];
                if ($before === 0) {
                    continue;
                }
                for ($recipient = 1; $recipient < $n; ++$recipient) {
                    if (($outside & (1 << $recipient)) !== 0 && $graph->allowed($giver, $recipient) && $back[$outside * $n + $recipient] > 0) {
                        $used[$giver][$recipient] = true;
                    }
                }
            }
        }
        for ($giver = 0; $giver < $n; ++$giver) {
            if (count($used[$giver] ?? []) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * The number of cycles from the path table.
     *
     * @param array<int, int> $table
     */
    private function total(ParticipantGraph $graph, array $table): int
    {
        $n     = $graph->size;
        $full  = (1 << $n) - 1;
        $total = 0;
        for ($vertex = 1; $vertex < $n; ++$vertex) {
            if ($graph->allowed($vertex, 0)) {
                $total += $table[$full * $n + $vertex];
            }
        }

        return $total;
    }

    /**
     * `P[mask * n + v]` for every mask containing participant 0.
     *
     * @return array<int, int>
     */
    private function table(ParticipantGraph $graph): array
    {
        $n     = $graph->size;
        $full  = (1 << $n) - 1;
        $table = array_fill(0, ($full + 1) * $n, 0);
        // The path made of participant 0 alone: mask 1, vertex 0.
        $table[$n] = 1;
        for ($mask = 1; $mask <= $full; $mask += 2) {
            for ($vertex = 0; $vertex < $n; ++$vertex) {
                $paths = $table[$mask * $n + $vertex];
                if ($paths === 0) {
                    continue;
                }
                for ($to = 1; $to < $n; ++$to) {
                    $bit = 1 << $to;
                    if (($mask & $bit) === 0 && $graph->allowed($vertex, $to)) {
                        $table[($mask | $bit) * $n + $to] += $paths;
                    }
                }
            }
        }

        return $table;
    }
}
