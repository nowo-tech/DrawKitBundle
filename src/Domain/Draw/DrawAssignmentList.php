<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Domain\Draw;

/**
 * The full result of the current version for an organizer the host allows (`DRAW_VIEW_ALL`, off unless
 * `security.organizer_can_view_all`, Q-DK-3). Every read is audited.
 */
final readonly class DrawAssignmentList
{
    /**
     * @param list<Assignment> $assignments in giver order (bytes)
     */
    public function __construct(public int $version, public array $assignments)
    {
    }
}
