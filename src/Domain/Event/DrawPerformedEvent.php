<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Domain\Event;

use Nowo\DrawKitBundle\Domain\Draw\DrawAlgorithm;
use Nowo\DrawKitBundle\Domain\Model\ActorRef;
use Nowo\DrawKitBundle\Domain\Model\DrawId;
use Nowo\DrawKitBundle\Domain\Model\DrawScope;

/**
 * A draw got its first result (after commit; contract section 10). Ids, version and counts: never a pair. Hosts send
 * "the draw is ready" notifications from it.
 */
final readonly class DrawPerformedEvent
{
    /**
     * Builds the event.
     */
    public function __construct(
        public DrawId $drawId,
        public DrawScope $scope,
        public int $version,
        public int $participantCount,
        public DrawAlgorithm $algorithm,
        public ActorRef $actor,
    ) {
    }
}
