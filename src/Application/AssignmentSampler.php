<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Application;

use Nowo\DrawKitBundle\Domain\Draw\DrawAlgorithm;
use Nowo\DrawKitBundle\Domain\Draw\DrawMode;
use Nowo\DrawKitBundle\Domain\Exception\DrawTooConstrainedException;
use Nowo\DrawKitBundle\Domain\Exception\InfeasibleDrawException;
use Nowo\DrawKitBundle\Domain\Port\RandomSourceInterface;

use function count;
use function range;

/**
 * Draws one assignment uniformly over the valid ones (contract section 6.3). Up to `limits.max_attempts` rounds of
 * Fisher–Yates over the canonical order with the random source, each kept only when every pair is allowed: conditioning
 * a uniform permutation on validity gives the uniform distribution on the valid set, whatever the number of attempts.
 * Derangement maps the permutation to `giver k → p[k]` (a bijection onto every assignment); single cycle maps it to
 * `p[k] → p[k+1]` (n-to-1 onto every cycle). When the attempts run out, the exact sampler of the mode takes over for
 * groups up to its cap; above it, DRAW_004. Stateless.
 */
final readonly class AssignmentSampler
{
    /**
     * Builds the sampler.
     */
    public function __construct(
        private RandomSourceInterface $random,
        private DrawKitSettings $settings,
        private ExactDerangementSampler $exactDerangement = new ExactDerangementSampler(),
        private ExactCycleSampler $exactCycle = new ExactCycleSampler(),
    ) {
    }

    /**
     * A uniform valid assignment of the graph in the mode.
     *
     * @throws InfeasibleDrawException when the exact sampler proves that none exists
     * @throws DrawTooConstrainedException when the attempts ran out above the exact sampler cap
     */
    public function sample(ParticipantGraph $graph, DrawMode $mode): SampleOutcome
    {
        $n = $graph->size;
        for ($attempt = 1; $attempt <= $this->settings->maxAttempts; ++$attempt) {
            $order = range(0, $n - 1);
            for ($i = $n - 1; $i >= 1; --$i) {
                $j                       = $this->random->int(0, $i);
                [$order[$i], $order[$j]] = [$order[$j], $order[$i]];
            }
            $recipients = $mode === DrawMode::Derangement ? $order : $this->cycle($order);
            if ($this->valid($graph, $recipients)) {
                return new SampleOutcome($recipients, DrawAlgorithm::Rejection, $attempt);
            }
        }
        $cap = $mode === DrawMode::Derangement ? $this->settings->exactMaxParticipants : $this->settings->exactCycleMaxParticipants;
        if ($n > $cap) {
            throw new DrawTooConstrainedException();
        }
        $exact = $mode === DrawMode::Derangement ? $this->exactDerangement->sample($graph, $this->random) : $this->exactCycle->sample($graph, $this->random);
        if ($exact === null) {
            throw new InfeasibleDrawException();
        }

        return new SampleOutcome($exact[0], DrawAlgorithm::ExactDp, $this->settings->maxAttempts, $exact[1]);
    }

    /**
     * `recipients[giver]` of the cycle `order[0] → order[1] → … → order[0]`.
     *
     * @param array<int, int> $order
     *
     * @return array<int, int>
     */
    private function cycle(array $order): array
    {
        $recipients = $order;
        $n          = count($order);
        foreach ($order as $position => $giver) {
            $recipients[$giver] = $order[($position + 1) % $n];
        }

        return $recipients;
    }

    /**
     * Whether every pair is allowed (no self, no exclusion).
     *
     * @param array<int, int> $recipients
     */
    private function valid(ParticipantGraph $graph, array $recipients): bool
    {
        foreach ($recipients as $giver => $recipient) {
            if (!$graph->allowed($giver, $recipient)) {
                return false;
            }
        }

        return true;
    }
}
