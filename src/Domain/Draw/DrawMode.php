<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Domain\Draw;

/**
 * The shape of the result (Q-DK-1): `derangement` (default) is uniform over every valid assignment; `single_cycle`
 * is uniform over the valid single loops through everybody.
 */
enum DrawMode: string
{
    case Derangement = 'derangement';
    case SingleCycle = 'single_cycle';
}
