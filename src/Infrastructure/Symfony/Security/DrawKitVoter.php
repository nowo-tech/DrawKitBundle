<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Infrastructure\Symfony\Security;

use Nowo\DrawKitBundle\Domain\Draw\DrawAction;
use Nowo\DrawKitBundle\Domain\Draw\DrawSubject;
use Nowo\DrawKitBundle\Domain\Model\ActorRef;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * `DRAW_CONFIGURE`, `DRAW_RUN`, `DRAW_REDO`, `DRAW_REVEAL`, `DRAW_VIEW_STATUS`, `DRAW_VIEW_ALL` on a {@see DrawSubject}:
 * the guard's decision (checker, then `nowo_draw_kit.access_check`) for the user of the token being voted on. A user the
 * checker gives no actor is refused. `DRAW_REVEAL` granted here still needs the actor to be a giver of the current
 * version when the operation runs.
 *
 * @extends Voter<string, DrawSubject>
 */
final class DrawKitVoter extends Voter
{
    /**
     * Builds the voter.
     */
    public function __construct(private readonly DrawKitGuard $guard)
    {
    }

    /**
     * {@inheritDoc}
     */
    protected function supports(string $attribute, mixed $subject): bool
    {
        return DrawAction::fromAttribute($attribute) instanceof DrawAction && $subject instanceof DrawSubject;
    }

    /**
     * {@inheritDoc}
     */
    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $action = DrawAction::fromAttribute($attribute);
        $user   = $token->getUser();
        $actor  = $this->guard->actorFor($user);
        if (!$action instanceof DrawAction || !$subject instanceof DrawSubject || !$actor instanceof ActorRef) {
            return false;
        }

        return $this->guard->isGrantedForUser($action, $subject, $actor, $user);
    }
}
