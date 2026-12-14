<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Domain\Draw;

use Nowo\DrawKitBundle\Domain\Model\DrawId;
use Nowo\DrawKitBundle\Domain\Model\DrawScope;

/**
 * What an access decision is about (contract section 9): the scope, and the draw id once the draw exists (null when a
 * draw is about to be created by `configure`).
 */
final readonly class DrawSubject
{
    /**
     * Builds the subject.
     */
    public function __construct(public DrawScope $scope, public ?DrawId $drawId = null)
    {
    }
}
