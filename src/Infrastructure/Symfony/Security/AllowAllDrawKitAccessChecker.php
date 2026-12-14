<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Infrastructure\Symfony\Security;

use Nowo\DrawKitBundle\Domain\Draw\DrawAction;
use Nowo\DrawKitBundle\Domain\Draw\DrawSubject;
use Nowo\DrawKitBundle\Domain\Model\ActorRef;
use Nowo\DrawKitBundle\Domain\Port\DrawKitAccessCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Grants every action. Demos only: selectable as `security.access_checker: allow_all` only together with
 * `security.allow_unauthenticated: true` (the configuration refuses it otherwise). Reveal still needs the actor to be a
 * giver, and `DRAW_VIEW_ALL` still needs `security.organizer_can_view_all`.
 */
final readonly class AllowAllDrawKitAccessChecker implements DrawKitAccessCheckerInterface
{
    /**
     * {@inheritDoc}
     */
    public function can(?object $user, DrawAction $action, DrawSubject $subject): bool
    {
        return true;
    }

    /**
     * {@inheritDoc}
     */
    public function canForActor(ActorRef $actor, DrawAction $action, DrawSubject $subject): bool
    {
        return true;
    }

    /**
     * The user identifier of a Symfony user, else null.
     */
    public function actorFor(?object $user): ?ActorRef
    {
        return $user instanceof UserInterface && $user->getUserIdentifier() !== '' ? new ActorRef($user->getUserIdentifier()) : null;
    }
}
