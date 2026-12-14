<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Infrastructure\Symfony\Security;

use Nowo\DrawKitBundle\Domain\Draw\DrawAction;
use Nowo\DrawKitBundle\Domain\Draw\DrawSubject;
use Nowo\DrawKitBundle\Domain\Model\ActorRef;
use Nowo\DrawKitBundle\Domain\Port\DrawAccessGateInterface;
use Nowo\DrawKitBundle\Domain\Port\DrawKitAccessCheckerInterface;
use Nowo\DrawKitBundle\Infrastructure\Symfony\Event\DrawAccessCheckEvent;
use Nowo\DrawKitBundle\Infrastructure\Symfony\Event\DrawKitEvents;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * The guard (house access pattern, contract section 9), asked by the application layer before every operation:
 *
 * - with a security user: the actor passed must be the user's actor ({@see actorFor()}, QDA-7), then the checker's
 *   `can($user, …)`;
 * - without one (console, Messenger, a host's API token): `canForActor($actor, …)`;
 * - then `nowo_draw_kit.access_check` listeners may grant or deny (a deny sticks);
 * - `DRAW_VIEW_ALL` is refused whatever the checker or a listener says while `security.organizer_can_view_all` is off.
 *
 * Deny by default: the default checker refuses everything. {@see isGranted()} reads the user from the token storage on
 * every call, {@see isGrantedForUser()} takes it from the caller (the voter's token); nothing is kept.
 */
final readonly class DrawKitGuard implements DrawAccessGateInterface
{
    /**
     * Builds the guard.
     */
    public function __construct(
        private DrawKitAccessCheckerInterface $checker,
        private EventDispatcherInterface $dispatcher,
        private bool $organizerCanViewAll = false,
        private ?TokenStorageInterface $tokens = null,
    ) {
    }

    /**
     * {@inheritDoc}
     */
    public function isGranted(DrawAction $action, DrawSubject $subject, ActorRef $actor): bool
    {
        return $this->isGrantedForUser($action, $subject, $actor, $this->tokens?->getToken()?->getUser());
    }

    /**
     * The same decision for a given security user instead of the token storage's one.
     */
    public function isGrantedForUser(DrawAction $action, DrawSubject $subject, ActorRef $actor, ?object $user): bool
    {
        if ($action === DrawAction::ViewAll && !$this->organizerCanViewAll) {
            return false;
        }
        // QDA-7: with a security user, the actor passed by the caller must be that user's actor; an operation called
        // for someone else (a forged or stale actor) is refused before any checker or listener sees it.
        if ($user !== null && $this->checker->actorFor($user)?->equals($actor) !== true) {
            return false;
        }
        $default = $user !== null ? $this->checker->can($user, $action, $subject) : $this->checker->canForActor($actor, $action, $subject);
        $event   = new DrawAccessCheckEvent($action, $subject, $actor, $user, $default);
        $this->dispatcher->dispatch($event, DrawKitEvents::ACCESS_CHECK);

        return $event->isGranted();
    }

    /**
     * The actor of a security user according to the checker.
     */
    public function actorFor(?object $user): ?ActorRef
    {
        return $this->checker->actorFor($user);
    }
}
