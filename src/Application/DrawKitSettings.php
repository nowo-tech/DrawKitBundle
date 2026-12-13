<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Application;

use Nowo\DrawKitBundle\Domain\Draw\DrawMode;

/**
 * The structural settings of the bundle (contract section 14), read-only for the whole process.
 */
final readonly class DrawKitSettings
{
    /**
     * Builds the settings (defaults = the contract's defaults).
     */
    public function __construct(
        public bool $onePerScope = true,
        public DrawMode $defaultMode = DrawMode::Derangement,
        public int $minParticipants = 2,
        public int $maxParticipants = 500,
        public int $maxExclusionsPerParticipant = 4,
        public int $maxAttempts = 10_000,
        public int $exactMaxParticipants = 16,
        public int $exactCycleMaxParticipants = 14,
        public int $supersededDays = 30,
        public bool $organizerCanViewAll = false,
        public bool $logReveals = true,
        public int $purgeBatch = 500,
    ) {
    }
}
