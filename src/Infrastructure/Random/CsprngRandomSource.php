<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Infrastructure\Random;

use Nowo\DrawKitBundle\Domain\Port\RandomSourceInterface;

use function random_int;

/**
 * The production random source (contract section 6.1): `random_int()`, the operating system's CSPRNG. PHP draws an
 * unbiased integer in the range (it rejects out-of-range values internally), so Fisher–Yates on it is uniform.
 */
final readonly class CsprngRandomSource implements RandomSourceInterface
{
    /**
     * {@inheritDoc}
     */
    public function int(int $min, int $max): int
    {
        return random_int($min, $max);
    }

    /**
     * {@inheritDoc}
     */
    public function isCryptographicallySecure(): bool
    {
        return true;
    }
}
