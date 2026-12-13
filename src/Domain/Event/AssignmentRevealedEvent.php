<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Domain\Event;

use Nowo\DrawKitBundle\Domain\Model\DrawId;
use Nowo\DrawKitBundle\Domain\Model\ParticipantRef;

/**
 * A giver revealed their assignment (contract section 10): the **giver** only, never the recipient.
 */
final readonly class AssignmentRevealedEvent
{
    /**
     * Builds the event.
     */
    public function __construct(public DrawId $drawId, public int $version, public ParticipantRef $giver, public bool $firstReveal)
    {
    }
}
