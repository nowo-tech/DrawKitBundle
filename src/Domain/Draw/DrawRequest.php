<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Domain\Draw;

use Nowo\DrawKitBundle\Domain\Model\ActorRef;
use Nowo\DrawKitBundle\Domain\Model\DrawId;
use Nowo\DrawKitBundle\Domain\Model\IdempotencyKey;
use Nowo\DrawKitBundle\Domain\Model\ParticipantRef;

/**
 * A run (first draw or redo) of a draw (contract section 5.2): the participants (unique by bytes, checked by the run),
 * the exclusions, the version the caller last saw (`If-Match`), the redo confirmation, the actor and an optional
 * idempotency key.
 */
final readonly class DrawRequest
{
    /** @var list<ParticipantRef> */
    public array $participants;

    /**
     * @param iterable<ParticipantRef> $participants
     */
    public function __construct(
        public DrawId $drawId,
        iterable $participants,
        public ActorRef $actor,
        public int $expectedVersion = 0,
        public bool $confirmRedraw = false,
        public ExclusionSet $exclusions = new ExclusionSet(),
        public ?IdempotencyKey $idempotencyKey = null,
    ) {
        $list = [];
        foreach ($participants as $participant) {
            $list[] = $participant;
        }
        $this->participants = $list;
    }
}
