<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Domain\Exception;

/**
 * DRAW_007: the actor is not a giver of the current version, or nothing was drawn (the two are not told apart).
 */
final class NoAssignmentException extends DrawKitException
{
    /**
     * Builds the exception with its static message.
     */
    public function __construct()
    {
        parent::__construct('No assignment to reveal.');
    }

    /**
     * {@inheritDoc}
     */
    public function errorCode(): string
    {
        return 'DRAW_007';
    }

    /**
     * {@inheritDoc}
     */
    public function httpStatus(): int
    {
        return 404;
    }
}
