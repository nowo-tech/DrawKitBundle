<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Domain\Draw;

/**
 * The status of a draw version: one `current` per draw at most, older ones `superseded` until the purge.
 */
enum DrawVersionStatus: string
{
    case Current    = 'current';
    case Superseded = 'superseded';
}
