<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Domain\Event;

use Nowo\DrawKitBundle\Domain\Model\ActorRef;
use Nowo\DrawKitBundle\Domain\Model\DrawId;
use Nowo\DrawKitBundle\Domain\Model\DrawScope;

/**
 * A draw was created or its metadata changed (after commit). Ids only.
 */
final readonly class DrawConfiguredEvent
{
    /**
     * Builds the event.
     */
    public function __construct(public DrawId $drawId, public DrawScope $scope, public bool $created, public ActorRef $actor)
    {
    }
}
