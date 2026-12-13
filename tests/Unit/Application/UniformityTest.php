<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Tests\Unit\Application;

use Nowo\DrawKitBundle\Application\AssignmentSampler;
use Nowo\DrawKitBundle\Application\DrawKitSettings;
use Nowo\DrawKitBundle\Application\ExactCycleSampler;
use Nowo\DrawKitBundle\Application\ExactDerangementSampler;
use Nowo\DrawKitBundle\Domain\Draw\DrawMode;
use Nowo\DrawKitBundle\Infrastructure\Random\CsprngRandomSource;
use Nowo\DrawKitBundle\Testing\SeededRandomSource;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function count;
use function implode;

/**
 * Uniformity of the samplers (contract section 13): many draws of a small group, every valid assignment must appear
 * and Pearson's chi-square against the uniform distribution must stay under the critical value. Seeded runs are
 * reproducible (α = 0.001); the CSPRNG run (production source) uses α = 10⁻⁶ so it practically never fails by chance.
 */
final class UniformityTest extends TestCase
{
    /** Chi-square critical values: degrees of freedom => [α = 0.001, α = 10⁻⁶]. */
    private const CRITICAL = [3 => [16.266, 30.665], 8 => [26.124, 42.701], 23 => [49.728, 70.55]];

    #[Test]
    public function rejectionSamplingIsUniformOverTheNineDerangementsOfFour(): void
    {
        $graph   = GraphFactory::graph(4);
        $sampler = new AssignmentSampler(new SeededRandomSource(20261213), new DrawKitSettings());
        $this->assertUniform(9, 90_000, static fn (): array => $sampler->sample($graph, DrawMode::Derangement)->recipients, 0);
    }

    #[Test]
    public function theProductionSourceIsUniformOverTheNineDerangementsOfFour(): void
    {
        $graph   = GraphFactory::graph(4);
        $sampler = new AssignmentSampler(new CsprngRandomSource(), new DrawKitSettings());
        $this->assertUniform(9, 90_000, static fn (): array => $sampler->sample($graph, DrawMode::Derangement)->recipients, 1);
    }

    #[Test]
    public function rejectionSamplingIsUniformWithTwoCouples(): void
    {
        $graph = GraphFactory::graph(4, GraphFactory::couples(4));
        self::assertSame(4, (new ExactDerangementSampler())->count($graph));
        $sampler = new AssignmentSampler(new SeededRandomSource(42), new DrawKitSettings());
        $this->assertUniform(4, 40_000, static fn (): array => $sampler->sample($graph, DrawMode::Derangement)->recipients, 0);
    }

    #[Test]
    public function theMixOfRejectionAndExactSamplingIsUniform(): void
    {
        // One attempt only: about half of the draws come from the exact sampler.
        $graph   = GraphFactory::graph(4, GraphFactory::couples(4));
        $sampler = new AssignmentSampler(new SeededRandomSource(99), new DrawKitSettings(maxAttempts: 1));
        $this->assertUniform(4, 40_000, static fn (): array => $sampler->sample($graph, DrawMode::Derangement)->recipients, 0);
    }

    #[Test]
    public function theExactDerangementSamplerAloneIsUniform(): void
    {
        $graph  = GraphFactory::graph(4);
        $exact  = new ExactDerangementSampler();
        $random = new SeededRandomSource(8);
        $this->assertUniform(9, 90_000, fn (): array => $this->exact($exact->sample($graph, $random)), 0);
    }

    #[Test]
    public function singleCycleRejectionIsUniformOverTheTwentyFourCyclesOfFive(): void
    {
        $graph   = GraphFactory::graph(5);
        $sampler = new AssignmentSampler(new SeededRandomSource(5), new DrawKitSettings());
        $this->assertUniform(24, 72_000, static fn (): array => $sampler->sample($graph, DrawMode::SingleCycle)->recipients, 0);
    }

    #[Test]
    public function theExactCycleSamplerAloneIsUniform(): void
    {
        $graph  = GraphFactory::graph(5);
        $exact  = new ExactCycleSampler();
        $random = new SeededRandomSource(6);
        $this->assertUniform(24, 72_000, fn (): array => $this->exact($exact->sample($graph, $random)), 0);
    }

    /**
     * Draws `$draws` times and checks the counts of the `$expected` outcomes.
     *
     * @param callable(): array<int, int> $draw
     * @param int $level 0 = α 0.001, 1 = α 10⁻⁶
     */
    private function assertUniform(int $expected, int $draws, callable $draw, int $level): void
    {
        $counts = [];
        for ($i = 0; $i < $draws; ++$i) {
            $key          = implode(',', $draw());
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }
        self::assertCount($expected, $counts, 'every valid assignment must come out');
        $mean = $draws / $expected;
        $chi  = 0.0;
        foreach ($counts as $count) {
            $chi += ($count - $mean) ** 2 / $mean;
        }
        $critical = self::CRITICAL[$expected - 1][$level];
        self::assertLessThan($critical, $chi, 'chi-square over ' . count($counts) . ' outcomes');
    }

    /**
     * The recipients of an exact sample.
     *
     * @param array{0: array<int, int>, 1: int}|null $sample
     *
     * @return array<int, int>
     */
    private function exact(?array $sample): array
    {
        self::assertNotNull($sample);

        return $sample[0];
    }
}
