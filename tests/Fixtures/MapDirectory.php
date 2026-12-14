<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Tests\Fixtures;

use Nowo\DrawKitBundle\Domain\Model\ActorRef;
use Nowo\DrawKitBundle\Domain\Model\DrawScope;
use Nowo\DrawKitBundle\Domain\Model\ParticipantRef;
use Nowo\DrawKitBundle\Domain\Port\ParticipantDirectoryInterface;

use function in_array;

/**
 * A host directory: actor => participant, plus the refused (non-member) participants.
 */
final readonly class MapDirectory implements ParticipantDirectoryInterface
{
    /**
     * @param array<string, string> $actors
     * @param list<string> $strangers
     */
    public function __construct(private array $actors = [], private array $strangers = [])
    {
    }

    public function participantFor(DrawScope $scope, ActorRef $actor): ?ParticipantRef
    {
        return isset($this->actors[$actor->value]) ? new ParticipantRef($this->actors[$actor->value]) : null;
    }

    public function isMember(DrawScope $scope, ParticipantRef $participant): bool
    {
        return !in_array($participant->value, $this->strangers, true);
    }
}
