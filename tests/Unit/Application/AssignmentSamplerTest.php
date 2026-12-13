<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Tests\Unit\Application;

use Nowo\DrawKitBundle\Application\AssignmentSampler;
use Nowo\DrawKitBundle\Application\AssignmentVerifier;
use Nowo\DrawKitBundle\Application\DrawKitSettings;
use Nowo\DrawKitBundle\Application\FeasibilityChecker;
use Nowo\DrawKitBundle\Application\SampleOutcome;
use Nowo\DrawKitBundle\Domain\Draw\DrawAlgorithm;
use Nowo\DrawKitBundle\Domain\Draw\DrawMode;
use Nowo\DrawKitBundle\Domain\Exception\DrawTooConstrainedException;
use Nowo\DrawKitBundle\Domain\Exception\InfeasibleDrawException;
use Nowo\DrawKitBundle\Testing\SeededRandomSource;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class AssignmentSamplerTest extends TestCase
{
    #[Test]
    public function rejectionSamplingFindsAValidAssignment(): void
    {
        $sampler = new AssignmentSampler(new SeededRandomSource(11), new DrawKitSettings());
        $outcome = $sampler->sample(GraphFactory::graph(6), DrawMode::Derangement);
        self::assertSame(DrawAlgorithm::Rejection, $outcome->algorithm);
        self::assertGreaterThanOrEqual(1, $outcome->attempts);
        self::assertNull($outcome->validCount);
        (new AssignmentVerifier())->verify(GraphFactory::graph(6), DrawMode::Derangement, $outcome->recipients);

        $cycle = $sampler->sample(GraphFactory::graph(6), DrawMode::SingleCycle);
        self::assertSame(1, $cycle->attempts, 'without exclusions every shuffled cycle is valid');
        (new AssignmentVerifier())->verify(GraphFactory::graph(6), DrawMode::SingleCycle, $cycle->recipients);
    }

    #[Test]
    public function theExactSamplerTakesOverWhenTheAttemptsRunOut(): void
    {
        $settings = new DrawKitSettings(maxAttempts: 1);
        $sampler  = new AssignmentSampler(new SeededRandomSource(5), $settings);
        // One valid assignment out of 4! = 24 permutations: a single attempt almost never finds it.
        $graph = GraphFactory::graph(4, [[0, 2], [0, 3], [1, 0], [1, 3], [2, 0], [2, 1], [3, 1], [3, 2]]);
        $exact = null;
        for ($i = 0; $i < 20 && !$exact instanceof SampleOutcome; ++$i) {
            $outcome = $sampler->sample($graph, DrawMode::Derangement);
            self::assertSame([1, 2, 3, 0], $outcome->recipients);
            if ($outcome->algorithm === DrawAlgorithm::ExactDp) {
                $exact = $outcome;
            }
        }
        self::assertNotNull($exact);
        self::assertSame(1, $exact->validCount);
        self::assertSame(1, $exact->attempts);
    }

    #[Test]
    public function singleCycleModeProvesInfeasibilityWithTheExactSampler(): void
    {
        $sampler  = new AssignmentSampler(new SeededRandomSource(5), new DrawKitSettings(maxAttempts: 50));
        $twoPairs = GraphFactory::graph(4, [[0, 2], [0, 3], [1, 2], [1, 3], [2, 0], [2, 1], [3, 0], [3, 1]]);
        self::assertTrue((new FeasibilityChecker())->hasPerfectMatching($twoPairs));
        $this->expectException(InfeasibleDrawException::class);
        $sampler->sample($twoPairs, DrawMode::SingleCycle);
    }

    #[Test]
    public function aboveTheExactCapTheDrawIsTooConstrained(): void
    {
        $sampler = new AssignmentSampler(new SeededRandomSource(5), new DrawKitSettings(maxAttempts: 1, exactMaxParticipants: 3, exactCycleMaxParticipants: 3));
        $graph   = GraphFactory::graph(4, [[0, 2], [0, 3], [1, 0], [1, 3], [2, 0], [2, 1], [3, 1], [3, 2]]);
        $refused = 0;
        foreach ([DrawMode::Derangement, DrawMode::SingleCycle] as $mode) {
            for ($i = 0; $i < 10; ++$i) {
                try {
                    $sampler->sample($graph, $mode);
                } catch (DrawTooConstrainedException) {
                    ++$refused;
                }
            }
        }
        self::assertGreaterThan(0, $refused);
    }

    #[Test]
    public function propertyEveryOutcomeIsValidOrRefusedForManySeedsAndSizes(): void
    {
        $verifier = new AssignmentVerifier();
        $checker  = new FeasibilityChecker();
        for ($seed = 1; $seed <= 120; ++$seed) {
            $random    = new SeededRandomSource($seed);
            $n         = $random->int(2, 40);
            $forbidden = [];
            for ($k = $random->int(0, $n); $k > 0; --$k) {
                $giver     = $random->int(0, $n - 1);
                $recipient = $random->int(0, $n - 1);
                if ($giver !== $recipient) {
                    $forbidden[] = [$giver, $recipient];
                }
            }
            $graph   = GraphFactory::graph($n, $forbidden);
            $mode    = $seed % 3 === 0 ? DrawMode::SingleCycle : DrawMode::Derangement;
            $sampler = new AssignmentSampler($random, new DrawKitSettings(maxAttempts: 2000));
            if (!$checker->hasPerfectMatching($graph)) {
                try {
                    $sampler->sample($graph, $mode);
                    self::fail('An infeasible configuration was drawn.');
                } catch (InfeasibleDrawException|DrawTooConstrainedException) {
                    self::addToAssertionCount(1);
                }

                continue;
            }
            try {
                $verifier->verify($graph, $mode, $sampler->sample($graph, $mode)->recipients);
            } catch (InfeasibleDrawException|DrawTooConstrainedException) {
                self::assertSame(DrawMode::SingleCycle, $mode, 'only a single cycle may be impossible with a perfect matching');
            }
        }
    }
}
