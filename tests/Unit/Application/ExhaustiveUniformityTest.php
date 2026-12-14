<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Tests\Unit\Application;

use Closure;
use Nowo\DrawKitBundle\Application\AssignmentSampler;
use Nowo\DrawKitBundle\Application\DrawKitSettings;
use Nowo\DrawKitBundle\Application\ExactCycleSampler;
use Nowo\DrawKitBundle\Application\ExactDerangementSampler;
use Nowo\DrawKitBundle\Application\ParticipantGraph;
use Nowo\DrawKitBundle\Domain\Draw\DrawMode;
use Nowo\DrawKitBundle\Domain\Exception\DrawTooConstrainedException;
use Nowo\DrawKitBundle\Domain\Port\RandomSourceInterface;
use Nowo\DrawKitBundle\Tests\Fixtures\EnumeratingRandomSource;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function array_filter;
use function array_keys;
use function array_slice;
use function array_values;
use function count;
use function implode;
use function intdiv;
use function ksort;
use function range;
use function sort;

use const ARRAY_FILTER_USE_KEY;

/**
 * QDA-11: every branch of the random source is enumerated (an odometer over each `int()` call), so the probability of
 * each outcome is computed exactly as a fraction, with no statistics: the exact samplers give each valid assignment
 * exactly `1/count`; one rejection attempt reaches each valid derangement by the same number of shuffles, and each
 * valid cycle by `n` shuffles (its `n` rotations).
 */
final class ExhaustiveUniformityTest extends TestCase
{
    /**
     * @return iterable<string, array{int, list<array{int, int}>}>
     */
    public static function graphs(): iterable
    {
        yield 'n=3 free' => [3, []];
        yield 'n=4 free' => [4, []];
        yield 'n=4 couples' => [4, GraphFactory::couples(4)];
        yield 'n=5 free' => [5, []];
        yield 'n=5 one way' => [5, [[0, 1], [2, 3], [4, 0]]];
        yield 'n=6 couples' => [6, GraphFactory::couples(6)];
    }

    /**
     * @param list<array{int, int}> $forbidden
     */
    #[Test]
    #[DataProvider('graphs')]
    public function theExactDerangementSamplerGivesEachAssignmentExactlyOneOverCount(int $n, array $forbidden): void
    {
        $graph   = GraphFactory::graph($n, $forbidden);
        $sampler = new ExactDerangementSampler();
        $odds    = self::enumerate(static fn (RandomSourceInterface $random): ?array => $sampler->sample($graph, $random)[0] ?? null);

        self::assertUniform($odds, $sampler->count($graph), self::valid($graph, DrawMode::Derangement));
    }

    /**
     * @param list<array{int, int}> $forbidden
     */
    #[Test]
    #[DataProvider('graphs')]
    public function theExactCycleSamplerGivesEachCycleExactlyOneOverCount(int $n, array $forbidden): void
    {
        $graph   = GraphFactory::graph($n, $forbidden);
        $sampler = new ExactCycleSampler();
        $odds    = self::enumerate(static fn (RandomSourceInterface $random): ?array => $sampler->sample($graph, $random)[0] ?? null);

        self::assertUniform($odds, $sampler->count($graph), self::valid($graph, DrawMode::SingleCycle));
    }

    /**
     * @param list<array{int, int}> $forbidden
     */
    #[Test]
    #[DataProvider('graphs')]
    public function oneRejectionAttemptReachesEachValidAssignmentEquallyOften(int $n, array $forbidden): void
    {
        $graph = GraphFactory::graph($n, $forbidden);
        foreach ([DrawMode::Derangement, DrawMode::SingleCycle] as $mode) {
            // One attempt and no exact fallback: every shuffle either is the outcome or is rejected.
            $odds = self::enumerate(static function (RandomSourceInterface $random) use ($graph, $mode): ?array {
                try {
                    return (new AssignmentSampler($random, new DrawKitSettings(maxAttempts: 1, exactMaxParticipants: 2, exactCycleMaxParticipants: 2)))->sample($graph, $mode)->recipients;
                } catch (DrawTooConstrainedException) {
                    return null;
                }
            });
            $valid = self::valid($graph, $mode);
            $found = array_keys(array_filter($odds, static fn (string $key): bool => $key !== '', ARRAY_FILTER_USE_KEY));
            sort($found);
            self::assertSame(array_keys($valid), $found, $mode->value . ': only valid assignments, and all of them');
            // Shuffles: n! in all; each valid derangement is one shuffle, each valid cycle n shuffles (its rotations).
            $per = $mode === DrawMode::Derangement ? 1 : $n;
            foreach ($valid as $key => $_) {
                self::assertSame(self::add([0, 1], [$per, self::factorial($n)]), $odds[$key], $mode->value . ' ' . $key);
            }
            self::assertSame(self::add([0, 1], [self::factorial($n) - $per * count($valid), self::factorial($n)]), $odds[''] ?? [0, 1], 'the rest is rejected');
        }
    }

    /**
     * Runs `$draw` over every branch of the random source and adds up each outcome's exact probability.
     *
     * @param Closure(RandomSourceInterface): (array<int, int>|null) $draw
     *
     * @return array<string, array{int, int}> outcome key (`''` for none) → reduced fraction [numerator, denominator]
     */
    private static function enumerate(Closure $draw): array
    {
        $odds   = [];
        $prefix = [];
        while (true) {
            $random  = new EnumeratingRandomSource($prefix);
            $outcome = $draw($random);
            $key     = $outcome === null ? '' : implode(',', $outcome);
            $weight  = 1;
            foreach ($random->ranges as $range) {
                $weight *= $range;
            }
            $odds[$key] = self::add($odds[$key] ?? [0, 1], [1, $weight]);
            // Next branch: the last call that still has a larger choice moves on; the calls after it restart at 0.
            $next = null;
            for ($i = count($random->choices) - 1; $i >= 0; --$i) {
                if ($random->ranges[$i] > $random->choices[$i] + 1) {
                    $next = [...array_slice($random->choices, 0, $i), $random->choices[$i] + 1];
                    break;
                }
            }
            if ($next === null) {
                return $odds;
            }
            $prefix = $next;
        }
    }

    /**
     * Every valid assignment of the graph in the mode, by brute force.
     *
     * @return array<string, true>
     */
    private static function valid(ParticipantGraph $graph, DrawMode $mode): array
    {
        $valid = [];
        foreach (self::permutations(range(0, $graph->size - 1)) as $recipients) {
            $ok = true;
            foreach ($recipients as $giver => $recipient) {
                $ok = $ok && $graph->allowed($giver, $recipient);
            }
            if ($ok && ($mode === DrawMode::Derangement || self::isOneCycle($recipients))) {
                $valid[implode(',', $recipients)] = true;
            }
        }
        ksort($valid);

        return $valid;
    }

    /**
     * @param array<string, array{int, int}> $odds
     * @param array<string, true> $valid
     */
    private static function assertUniform(array $odds, int $count, array $valid): void
    {
        self::assertCount($count, $valid, 'the sampler counts every valid assignment');
        ksort($odds);
        self::assertSame(array_keys($valid), array_keys($odds), 'only valid assignments, and all of them');
        foreach ($odds as $key => $fraction) {
            self::assertSame([1, $count], $fraction, $key);
        }
    }

    /**
     * @param list<int> $items
     *
     * @return iterable<list<int>>
     */
    private static function permutations(array $items): iterable
    {
        if (count($items) <= 1) {
            yield $items;

            return;
        }
        foreach ($items as $index => $item) {
            $rest = $items;
            unset($rest[$index]);
            foreach (self::permutations(array_values($rest)) as $tail) {
                yield [$item, ...$tail];
            }
        }
    }

    /**
     * @param array<int, int> $recipients
     */
    private static function isOneCycle(array $recipients): bool
    {
        $seen = 0;
        $at   = 0;
        do {
            $at = $recipients[$at];
            ++$seen;
        } while ($at !== 0);

        return $seen === count($recipients);
    }

    /**
     * @param array{int, int} $a
     * @param array{int, int} $b
     *
     * @return array{int, int}
     */
    private static function add(array $a, array $b): array
    {
        $numerator   = $a[0] * $b[1] + $b[0] * $a[1];
        $denominator = $a[1] * $b[1];
        $gcd         = self::gcd($numerator, $denominator);

        return [intdiv($numerator, $gcd), intdiv($denominator, $gcd)];
    }

    private static function gcd(int $a, int $b): int
    {
        while ($b !== 0) {
            [$a, $b] = [$b, $a % $b];
        }

        return $a;
    }

    private static function factorial(int $n): int
    {
        return $n <= 1 ? 1 : $n * self::factorial($n - 1);
    }
}
