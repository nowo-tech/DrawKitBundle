<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Domain\Exception;

/**
 * DRAW_009: with three or more participants, the exclusions leave a giver fewer than two possible recipients, or a
 * recipient fewer than two possible givers: such a pair would be forced and deducible (QDA-1). Checked before any random
 * draw; nothing was written.
 */
final class ExclusionsTooRestrictiveException extends DrawKitException
{
    /**
     * Builds the exception with its static message.
     */
    public function __construct()
    {
        parent::__construct('Every participant must keep at least two possible recipients and two possible givers.');
    }

    /**
     * {@inheritDoc}
     */
    public function errorCode(): string
    {
        return 'DRAW_009';
    }

    /**
     * {@inheritDoc}
     */
    public function httpStatus(): int
    {
        return 422;
    }
}
