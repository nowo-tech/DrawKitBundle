<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Domain\Event;

use Nowo\DrawKitBundle\Domain\Draw\DrawAlgorithm;
use Nowo\DrawKitBundle\Domain\Model\ActorRef;
use Nowo\DrawKitBundle\Domain\Model\DrawId;
use Nowo\DrawKitBundle\Domain\Model\DrawScope;

/**
 * A draw was redone (after commit): the new version superseded `$supersededVersion`, whose results can no longer be
 * revealed. Never a pair.
 */
final readonly class DrawRedoneEvent
{
    /**
     * Builds the event.
     */
    public function __construct(
        public DrawId $drawId,
        public DrawScope $scope,
        public int $version,
        public int $supersededVersion,
        public int $participantCount,
        public DrawAlgorithm $algorithm,
        public ActorRef $actor,
    ) {
    }
}
