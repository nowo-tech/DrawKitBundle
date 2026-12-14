<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Domain\Port;

use Nowo\DrawKitBundle\Domain\Draw\DrawAction;
use Nowo\DrawKitBundle\Domain\Draw\DrawSubject;
use Nowo\DrawKitBundle\Domain\Model\ActorRef;

/**
 * The house access checker (REQ-UI-002, contract section 9): the host maps who may configure, run, redo, reveal and
 * view a draw (first consumer app: organizer ⇒ configure / run / redo / view status; member ⇒ view status / reveal). The
 * default denies everything (Q-DK-10). `$user` is the host's security user or null.
 */
interface DrawKitAccessCheckerInterface
{
    /**
     * Whether the security user may run the action on the subject.
     */
    public function can(?object $user, DrawAction $action, DrawSubject $subject): bool;

    /**
     * The same decision for an actor without a security token (console, Messenger, a host's API token).
     */
    public function canForActor(ActorRef $actor, DrawAction $action, DrawSubject $subject): bool;

    /**
     * The actor of a security user, or null when the user cannot act on draws.
     */
    public function actorFor(?object $user): ?ActorRef;
}
