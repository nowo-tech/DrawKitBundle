<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Application;

use Nowo\DrawKitBundle\Domain\Draw\DrawAlgorithm;

/**
 * A sampled assignment by index (`recipients[giver] = recipient` in canonical order), how it was drawn, the attempts
 * used and, from the exact sampler, the number of valid assignments.
 */
final readonly class SampleOutcome
{
    /**
     * @param array<int, int> $recipients
     */
    public function __construct(
        public array $recipients,
        public DrawAlgorithm $algorithm,
        public int $attempts,
        public ?int $validCount = null,
    ) {
    }
}
