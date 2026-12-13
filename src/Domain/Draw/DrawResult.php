<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Domain\Draw;

/**
 * The outcome of a run (contract section 5.2): the new version, the count, whether every participant can deduce the
 * whole draw (`inferable`, F3: n ≤ 3, or a configuration with one valid assignment only), the algorithm and attempts,
 * and whether it is the stored result of an idempotent replay. **No pairs.**.
 */
final readonly class DrawResult
{
    /** Up to this many participants, everybody can deduce the whole draw. */
    public const INFERABLE_MAX = 3;

    /**
     * Builds the result.
     */
    public function __construct(
        public int $version,
        public int $participantCount,
        public bool $inferable,
        public DrawAlgorithm $algorithm,
        public int $attempts,
        public bool $replayed = false,
    ) {
    }

    /**
     * The strong ETag of the version a host returns (`"draw-<id>-v<n>"`, F6).
     */
    public function etag(string $drawId): string
    {
        return '"draw-' . $drawId . '-v' . $this->version . '"';
    }
}
