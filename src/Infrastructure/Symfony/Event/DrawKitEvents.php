<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Infrastructure\Symfony\Event;

/**
 * Event names of the bundle (the domain events are dispatched by class name).
 */
final class DrawKitEvents
{
    /** {@see DrawAccessCheckEvent}: grant or deny an action on a draw (house access pattern, REQ-UI-002). */
    public const ACCESS_CHECK = 'nowo_draw_kit.access_check';
}
