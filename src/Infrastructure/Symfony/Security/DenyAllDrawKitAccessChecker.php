<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Infrastructure\Symfony\Security;

use Nowo\DrawKitBundle\Domain\Draw\DrawAction;
use Nowo\DrawKitBundle\Domain\Draw\DrawSubject;
use Nowo\DrawKitBundle\Domain\Model\ActorRef;
use Nowo\DrawKitBundle\Domain\Port\DrawKitAccessCheckerInterface;

/**
 * The default checker (Q-DK-10): denies everything. Who organizes or joins a draw is host data (plan membership), not
 * a role, so the host maps it with `security.access_checker` or the `nowo_draw_kit.access_check` event.
 */
final readonly class DenyAllDrawKitAccessChecker implements DrawKitAccessCheckerInterface
{
    /**
     * {@inheritDoc}
     */
    public function can(?object $user, DrawAction $action, DrawSubject $subject): bool
    {
        return false;
    }

    /**
     * {@inheritDoc}
     */
    public function canForActor(ActorRef $actor, DrawAction $action, DrawSubject $subject): bool
    {
        return false;
    }

    /**
     * {@inheritDoc}
     */
    public function actorFor(?object $user): ?ActorRef
    {
        return null;
    }
}
