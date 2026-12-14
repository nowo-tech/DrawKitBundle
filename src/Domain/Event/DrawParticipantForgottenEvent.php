<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Domain\Event;

use Nowo\DrawKitBundle\Domain\Model\DrawId;

/**
 * A participant was replaced by the erased placeholder in a draw (contract section 12; after commit). The forgotten
 * ref is not carried.
 */
final readonly class DrawParticipantForgottenEvent
{
    /**
     * Builds the event.
     *
     * @param int $rows assignment rows rewritten in the draw (every version)
     */
    public function __construct(public DrawId $drawId, public int $rows)
    {
    }
}
