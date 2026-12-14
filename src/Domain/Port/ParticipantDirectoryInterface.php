<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Domain\Port;

use Nowo\DrawKitBundle\Domain\Model\ActorRef;
use Nowo\DrawKitBundle\Domain\Model\DrawScope;
use Nowo\DrawKitBundle\Domain\Model\ParticipantRef;

/**
 * The host's link between actors and participants (`participant_directory`, optional). The default treats the actor
 * ref as the participant ref and accepts every participant; the first consumer app maps an account to its membership in the plan.
 */
interface ParticipantDirectoryInterface
{
    /**
     * The participant the actor is in the scope, or null (then the actor has nothing to reveal).
     */
    public function participantFor(DrawScope $scope, ActorRef $actor): ?ParticipantRef;

    /**
     * Whether the participant may take part in a draw of the scope (a run refuses others with DRAW_002).
     */
    public function isMember(DrawScope $scope, ParticipantRef $participant): bool;
}
