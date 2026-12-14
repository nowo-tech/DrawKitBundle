<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Domain\Draw;

use Nowo\DrawKitBundle\Domain\Model\ParticipantRef;

/**
 * A directed exclusion: the giver must not draw the forbidden recipient.
 */
final readonly class Exclusion
{
    /**
     * Builds the exclusion.
     */
    public function __construct(public ParticipantRef $giver, public ParticipantRef $forbiddenRecipient)
    {
    }
}
