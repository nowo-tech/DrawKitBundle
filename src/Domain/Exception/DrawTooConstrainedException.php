<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Domain\Exception;

/**
 * DRAW_004: feasible as far as checked, but the attempts ran out and the group is above the exact sampler cap; nothing was written.
 */
final class DrawTooConstrainedException extends DrawKitException
{
    /**
     * Builds the exception with its static message.
     */
    public function __construct()
    {
        parent::__construct('The draw is too constrained: no assignment was found within the attempt limit.');
    }

    /**
     * {@inheritDoc}
     */
    public function errorCode(): string
    {
        return 'DRAW_004';
    }

    /**
     * {@inheritDoc}
     */
    public function httpStatus(): int
    {
        return 422;
    }
}
