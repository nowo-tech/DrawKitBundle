<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Domain\Port;

/**
 * The only source of randomness of the samplers (contract section 6.1). Production: `random_int()` (CSPRNG,
 * unbiased). The container refuses another source outside the `test` environment.
 */
interface RandomSourceInterface
{
    /**
     * A uniformly distributed integer in `[$min, $max]` (both included).
     */
    public function int(int $min, int $max): int;

    /**
     * Whether the source is cryptographically secure (only such a source may run outside tests).
     */
    public function isCryptographicallySecure(): bool;
}
