<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Domain\Draw;

use Nowo\DrawKitBundle\Domain\Model\ParticipantRef;

/**
 * What a participant learns on reveal (contract section 5.2): the version and their own recipient (the host resolves
 * the display name), and whether this was their first reveal of that version.
 */
final readonly class RevealedAssignment
{
    /**
     * Builds the reveal.
     */
    public function __construct(public int $version, public ParticipantRef $recipient, public bool $firstReveal)
    {
    }
}
