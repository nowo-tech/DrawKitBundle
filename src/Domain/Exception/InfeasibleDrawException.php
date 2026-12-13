<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Domain\Exception;

/**
 * DRAW_003: no valid assignment exists (Hall violation, or no single cycle in that mode); nothing was written.
 */
final class InfeasibleDrawException extends DrawKitException
{
    /**
     * Builds the exception with its static message.
     */
    public function __construct()
    {
        parent::__construct('No valid assignment exists for these participants and exclusions.');
    }

    /**
     * {@inheritDoc}
     */
    public function errorCode(): string
    {
        return 'DRAW_003';
    }

    /**
     * {@inheritDoc}
     */
    public function httpStatus(): int
    {
        return 422;
    }
}
