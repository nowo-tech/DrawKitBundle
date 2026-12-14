<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Testing;

use Nowo\DrawKitBundle\Domain\Port\RandomSourceInterface;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;

/**
 * A reproducible random source for tests only (contract section 6.1): PHP's `Randomizer` on a seeded Xoshiro256**
 * engine (unbiased ranges). Not cryptographically secure, so the container refuses it outside the `test` environment.
 */
final class SeededRandomSource implements RandomSourceInterface
{
    private readonly Randomizer $randomizer;

    /**
     * Seeds the engine.
     */
    public function __construct(int $seed = 1)
    {
        $this->randomizer = new Randomizer(new Xoshiro256StarStar($seed));
    }

    /**
     * {@inheritDoc}
     */
    public function int(int $min, int $max): int
    {
        // @igor-ignore - the engine state is the purpose of a seeded test source; never wired outside tests.
        return $this->randomizer->getInt($min, $max);
    }

    /**
     * {@inheritDoc}
     */
    public function isCryptographicallySecure(): bool
    {
        return false;
    }
}
