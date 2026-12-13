<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Domain\Draw;

use function strtoupper;

/**
 * The actions the access gate decides (contract section 5.3), with their voter attributes (`DRAW_*`).
 */
enum DrawAction: string
{
    case Configure  = 'configure';
    case Run        = 'run';
    case Redo       = 'redo';
    case Reveal     = 'reveal';
    case ViewStatus = 'view_status';
    case ViewAll    = 'view_all';

    /**
     * The voter attribute (`DRAW_CONFIGURE`, …).
     */
    public function attribute(): string
    {
        return 'DRAW_' . strtoupper($this->value);
    }

    /**
     * The action of a voter attribute, or null.
     */
    public static function fromAttribute(string $attribute): ?self
    {
        foreach (self::cases() as $case) {
            if ($case->attribute() === $attribute) {
                return $case;
            }
        }

        return null;
    }
}
