<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Tests\Fixtures;

use Nowo\DrawKitBundle\Domain\Draw\DrawAction;
use Nowo\DrawKitBundle\Domain\Draw\DrawSubject;
use Nowo\DrawKitBundle\Domain\Model\ActorRef;
use Nowo\DrawKitBundle\Domain\Port\DrawKitAccessCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

use function in_array;

/**
 * A host checker: users with ROLE_ORGANIZER may do everything, other users reveal and view the status; actors
 * without a user (console) get the actions listed for them.
 */
final readonly class RoleChecker implements DrawKitAccessCheckerInterface
{
    /**
     * @param array<string, list<string>> $actors
     */
    public function __construct(private array $actors = ['system' => ['view_status']])
    {
    }

    public function can(?object $user, DrawAction $action, DrawSubject $subject): bool
    {
        if (!$user instanceof UserInterface) {
            return false;
        }

        return in_array('ROLE_ORGANIZER', $user->getRoles(), true) || in_array($action, [DrawAction::Reveal, DrawAction::ViewStatus], true);
    }

    public function canForActor(ActorRef $actor, DrawAction $action, DrawSubject $subject): bool
    {
        return in_array($action->value, $this->actors[$actor->value] ?? [], true);
    }

    public function actorFor(?object $user): ?ActorRef
    {
        return $user instanceof UserInterface ? new ActorRef($user->getUserIdentifier()) : null;
    }
}
