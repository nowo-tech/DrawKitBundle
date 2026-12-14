<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Tests\Unit\Application;

use Nowo\DrawKitBundle\Application\AssignmentVerifier;
use Nowo\DrawKitBundle\Application\ExactCycleSampler;
use Nowo\DrawKitBundle\Application\ExactDerangementSampler;
use Nowo\DrawKitBundle\Domain\Draw\DrawMode;
use Nowo\DrawKitBundle\Testing\SeededRandomSource;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ExactSamplersTest extends TestCase
{
    #[Test]
    public function derangementCountsAreTheSubfactorials(): void
    {
        $sampler = new ExactDerangementSampler();
        foreach ([2 => 1, 3 => 2, 4 => 9, 5 => 44, 6 => 265, 7 => 1854, 8 => 14833] as $n => $count) {
            self::assertSame($count, $sampler->count(GraphFactory::graph($n)));
        }
        // Two couples (4 people): only the two "swap the couples" assignments and their crossings remain.
        self::assertSame(4, $sampler->count(GraphFactory::graph(4, GraphFactory::couples(4))));
    }

    #[Test]
    public function cycleCountsAreFactorialsOfNMinusOne(): void
    {
        $sampler = new ExactCycleSampler();
        foreach ([2 => 1, 3 => 2, 4 => 6, 5 => 24, 6 => 120] as $n => $count) {
            self::assertSame($count, $sampler->count(GraphFactory::graph($n)));
        }
    }

    #[Test]
    public function samplesAreValid(): void
    {
        $random      = new SeededRandomSource(3);
        $verifier    = new AssignmentVerifier();
        $derangement = new ExactDerangementSampler();
        $cycle       = new ExactCycleSampler();
        foreach ([4, 5, 9, 12] as $n) {
            $graph  = GraphFactory::graph($n, GraphFactory::couples($n));
            $sample = $derangement->sample($graph, $random);
            self::assertNotNull($sample);
            $verifier->verify($graph, DrawMode::Derangement, $sample[0]);
            $cyclic = $cycle->sample($graph, $random);
            self::assertNotNull($cyclic);
            $verifier->verify($graph, DrawMode::SingleCycle, $cyclic[0]);
        }
    }

    #[Test]
    public function infeasibleGraphsGiveNothing(): void
    {
        $random = new SeededRandomSource(1);
        $graph  = GraphFactory::graph(3, [[0, 1], [1, 0]]);
        self::assertNull((new ExactDerangementSampler())->sample($graph, $random));
        // A perfect matching exists ((p0 p1)(p2 p3)) but no single cycle.
        $twoPairs = GraphFactory::graph(4, [[0, 2], [0, 3], [1, 2], [1, 3], [2, 0], [2, 1], [3, 0], [3, 1]]);
        self::assertSame(1, (new ExactDerangementSampler())->count($twoPairs));
        self::assertNull((new ExactCycleSampler())->sample($twoPairs, $random));
        self::assertSame(0, (new ExactCycleSampler())->count($twoPairs));
    }
}
