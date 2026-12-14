<?php

declare(strict_types=1);

namespace App\Draw;

use Nowo\DrawKitBundle\Domain\Draw\DrawAction;
use Nowo\DrawKitBundle\Domain\Draw\DrawSubject;
use Nowo\DrawKitBundle\Domain\Model\ActorRef;
use Nowo\DrawKitBundle\Domain\Port\DrawKitAccessCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

use function in_array;

/**
 * Host access mapping (`nowo_draw_kit.security.access_checker`), first consumer app style: the organizer configures, runs, redoes
 * and views the status; members reveal their own recipient and view the status; nobody views every pair (DRAW_VIEW_ALL
 * stays off); the console (`system`) may only read the status. Everything else is denied.
 */
final readonly class DemoAccessChecker implements DrawKitAccessCheckerInterface
{
    private const ORGANIZER = [DrawAction::Configure, DrawAction::Run, DrawAction::Redo, DrawAction::ViewStatus];

    private const MEMBER = [DrawAction::Reveal, DrawAction::ViewStatus];

    public function can(?object $user, DrawAction $action, DrawSubject $subject): bool
    {
        $actor = $this->actorFor($user);

        return $actor instanceof ActorRef && $this->allowed($actor, $action);
    }

    public function canForActor(ActorRef $actor, DrawAction $action, DrawSubject $subject): bool
    {
        return $actor->isSystem() ? $action === DrawAction::ViewStatus : $this->allowed($actor, $action);
    }

    public function actorFor(?object $user): ?ActorRef
    {
        return $user instanceof UserInterface ? new ActorRef($user->getUserIdentifier()) : null;
    }

    private function allowed(ActorRef $actor, DrawAction $action): bool
    {
        if ($actor->value === DemoGroup::ORGANIZER) {
            return in_array($action, self::ORGANIZER, true);
        }

        return in_array($actor->value, DemoGroup::MEMBERS, true) && in_array($action, self::MEMBER, true);
    }
}
