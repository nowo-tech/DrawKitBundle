<?php

declare(strict_types=1);

namespace App\Draw;

use Nowo\DrawKitBundle\Domain\Model\DrawScope;

/**
 * The demo group: one plan (`plan:demo`), its five members and the organizer. In a real host this is the host's own
 * membership data (first consumer app: the plan members).
 */
final class DemoGroup
{
    /** Organizer username (configures, runs and redoes the draw; not a participant). */
    public const ORGANIZER = 'org';

    /** Member usernames; the participant ref of a member is its username. */
    public const MEMBERS = ['alice', 'bob', 'carol', 'dan', 'eve'];

    /** Couples the organizer may exclude (they do not give to each other). */
    public const COUPLES = ['alice-bob' => ['alice', 'bob'], 'carol-dan' => ['carol', 'dan']];

    /**
     * The scope of the demo draw.
     */
    public static function scope(): DrawScope
    {
        return new DrawScope('plan', 'demo');
    }
}
