<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Domain\Port;

use Nowo\DrawKitBundle\Domain\Draw\DrawAction;
use Nowo\DrawKitBundle\Domain\Draw\DrawSubject;
use Nowo\DrawKitBundle\Domain\Model\ActorRef;

/**
 * The access decision the application layer asks before every operation (re-checked on each call). The Symfony
 * implementation is the guard: the checker, then the `nowo_draw_kit.access_check` event; `DRAW_VIEW_ALL` is never
 * granted while `security.organizer_can_view_all` is off.
 */
interface DrawAccessGateInterface
{
    /**
     * Whether the actor may run the action on the subject.
     */
    public function isGranted(DrawAction $action, DrawSubject $subject, ActorRef $actor): bool;
}
