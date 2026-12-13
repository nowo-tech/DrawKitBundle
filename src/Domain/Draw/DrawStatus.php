<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Domain\Draw;

use DateTimeImmutable;
use Nowo\DrawKitBundle\Domain\Model\DrawId;
use Nowo\DrawKitBundle\Domain\Model\DrawScope;
use Nowo\DrawKitBundle\Domain\Model\ExchangeDate;
use Nowo\DrawKitBundle\Domain\Model\Money;

/**
 * The public state of a draw (contract section 5.2): version, counts, metadata, whether the asking actor is a
 * participant and has revealed, and how many have revealed (Q-DK-6: a count, never who). **No pairs.**.
 */
final readonly class DrawStatus
{
    /**
     * Builds the status.
     */
    public function __construct(
        public DrawId $drawId,
        public DrawScope $scope,
        public DrawMode $mode,
        public int $version,
        public int $participantCount,
        public ?Money $budget,
        public ?ExchangeDate $date,
        public ?DateTimeImmutable $drawnAt,
        public bool $inferable,
        public bool $actorIsParticipant,
        public bool $actorHasRevealed,
        public int $revealedCount,
    ) {
    }
}
