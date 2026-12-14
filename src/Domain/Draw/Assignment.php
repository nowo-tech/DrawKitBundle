<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Domain\Draw;

use Nowo\DrawKitBundle\Domain\Model\ParticipantRef;

/**
 * One pair of a drawn result: the giver gives to the recipient. Never in an event, an audit record or a log.
 */
final readonly class Assignment
{
    /**
     * Builds the pair.
     */
    public function __construct(public ParticipantRef $giver, public ParticipantRef $recipient)
    {
    }
}
