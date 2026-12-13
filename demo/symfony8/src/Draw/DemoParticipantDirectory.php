<?php

declare(strict_types=1);

namespace App\Draw;

use Nowo\DrawKitBundle\Domain\Model\ActorRef;
use Nowo\DrawKitBundle\Domain\Model\DrawScope;
use Nowo\DrawKitBundle\Domain\Model\ParticipantRef;
use Nowo\DrawKitBundle\Domain\Port\ParticipantDirectoryInterface;

use function in_array;

/**
 * Host directory (`nowo_draw_kit.participant_directory`): a member's participant ref is its username; the organizer
 * and the console are not participants; only the five members may be drawn.
 */
final readonly class DemoParticipantDirectory implements ParticipantDirectoryInterface
{
    public function participantFor(DrawScope $scope, ActorRef $actor): ?ParticipantRef
    {
        return in_array($actor->value, DemoGroup::MEMBERS, true) ? new ParticipantRef($actor->value) : null;
    }

    public function isMember(DrawScope $scope, ParticipantRef $participant): bool
    {
        return in_array($participant->value, DemoGroup::MEMBERS, true);
    }
}
