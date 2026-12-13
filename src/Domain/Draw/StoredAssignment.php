<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Domain\Draw;

use DateTimeImmutable;
use Nowo\DrawKitBundle\Domain\Model\DrawId;
use Nowo\DrawKitBundle\Domain\Model\ParticipantRef;
use Nowo\DrawKitBundle\Domain\Port\AssignmentCipherInterface;

/**
 * A stored assignment row (contract section 8.1): the giver, the stored recipient (the plain ref, or the sealed value
 * of the {@see AssignmentCipherInterface}) and when the giver first revealed it.
 */
final readonly class StoredAssignment
{
    /**
     * Builds the row snapshot.
     */
    public function __construct(
        public DrawId $drawId,
        public int $version,
        public ParticipantRef $giver,
        public string $storedRecipient,
        public ?DateTimeImmutable $revealedAt,
    ) {
    }
}
