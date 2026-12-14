<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Infrastructure\Symfony\Event;

use Nowo\DrawKitBundle\Domain\Draw\DrawAction;
use Nowo\DrawKitBundle\Domain\Draw\DrawSubject;
use Nowo\DrawKitBundle\Domain\Model\ActorRef;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * `nowo_draw_kit.access_check` (contract section 9): dispatched before every operation with the action, the subject,
 * the actor, the security user (null in the console or without a token) and the checker's decision. `grant()` /
 * `deny()` override it; a deny sticks, so one listener can never re-open what another closed. A grant of `DRAW_VIEW_ALL`
 * has no effect while `security.organizer_can_view_all` is off.
 */
final class DrawAccessCheckEvent extends Event
{
    private bool $granted = false;

    private bool $denied = false;

    /**
     * Builds the event.
     */
    public function __construct(
        public readonly DrawAction $action,
        public readonly DrawSubject $subject,
        public readonly ActorRef $actor,
        public readonly ?object $user,
        public readonly bool $defaultGranted,
    ) {
    }

    /**
     * Grants (ignored after a deny).
     */
    public function grant(): void
    {
        if (!$this->denied) {
            // @igor-ignore - per-call event object, not a shared worker service.
            $this->granted = true;
        }
    }

    /**
     * Denies (sticks).
     */
    public function deny(): void
    {
        // @igor-ignore - per-call event object, not a shared worker service.
        $this->denied = true;
        // @igor-ignore - per-call event object, not a shared worker service.
        $this->granted = false;
    }

    /**
     * Whether a listener denied.
     */
    public function isDenied(): bool
    {
        return $this->denied;
    }

    /**
     * The final decision: denied ⇒ false, granted ⇒ true, else the default.
     */
    public function isGranted(): bool
    {
        return !$this->denied && ($this->granted || $this->defaultGranted);
    }
}
