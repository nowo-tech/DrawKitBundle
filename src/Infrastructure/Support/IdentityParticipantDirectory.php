<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Infrastructure\Support;

use Nowo\DrawKitBundle\Domain\Model\ActorRef;
use Nowo\DrawKitBundle\Domain\Model\DrawScope;
use Nowo\DrawKitBundle\Domain\Model\ParticipantRef;
use Nowo\DrawKitBundle\Domain\Port\ParticipantDirectoryInterface;

/**
 * The default participant directory: an actor is the participant with the same ref (the console actor is nobody), and
 * every participant may take part. Hosts whose participants are not their actors set `participant_directory`.
 */
final readonly class IdentityParticipantDirectory implements ParticipantDirectoryInterface
{
    /**
     * {@inheritDoc}
     */
    public function participantFor(DrawScope $scope, ActorRef $actor): ?ParticipantRef
    {
        return $actor->isSystem() ? null : new ParticipantRef($actor->value);
    }

    /**
     * {@inheritDoc}
     */
    public function isMember(DrawScope $scope, ParticipantRef $participant): bool
    {
        return true;
    }
}
