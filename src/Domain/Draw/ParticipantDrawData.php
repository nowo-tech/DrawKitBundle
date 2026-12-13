<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Domain\Draw;

use DateTimeImmutable;
use Nowo\DrawKitBundle\Domain\Model\DrawId;
use Nowo\DrawKitBundle\Domain\Model\DrawScope;
use Nowo\DrawKitBundle\Domain\Model\ParticipantRef;

/**
 * One entry of a participant's data export (contract section 12): a current draw they give in, their own recipient,
 * and when they revealed it. Never who gives to them (that is the other participant's data).
 */
final readonly class ParticipantDrawData
{
    /**
     * Builds the entry.
     */
    public function __construct(
        public DrawId $drawId,
        public DrawScope $scope,
        public int $version,
        public ParticipantRef $recipient,
        public ?DateTimeImmutable $revealedAt,
    ) {
    }
}
