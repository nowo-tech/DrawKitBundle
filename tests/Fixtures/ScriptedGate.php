<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Tests\Fixtures;

use Nowo\DrawKitBundle\Domain\Draw\DrawAction;
use Nowo\DrawKitBundle\Domain\Draw\DrawSubject;
use Nowo\DrawKitBundle\Domain\Model\ActorRef;
use Nowo\DrawKitBundle\Domain\Port\DrawAccessGateInterface;

use function in_array;

/**
 * Grants per actor and action (`actor => list of action values`); `*` grants every action to an actor.
 */
final class ScriptedGate implements DrawAccessGateInterface
{
    /** @var list<array{DrawAction, ActorRef}> */
    public array $asked = [];

    /**
     * @param array<string, list<string>> $grants
     */
    public function __construct(public array $grants = [])
    {
    }

    public function isGranted(DrawAction $action, DrawSubject $subject, ActorRef $actor): bool
    {
        $this->asked[] = [$action, $actor];
        $granted       = $this->grants[$actor->value] ?? [];

        return in_array('*', $granted, true) || in_array($action->value, $granted, true);
    }
}
