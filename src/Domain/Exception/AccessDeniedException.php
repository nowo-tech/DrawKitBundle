<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Domain\Exception;

/**
 * ACCESS_002: the access gate refused the action (deny by default).
 */
final class AccessDeniedException extends DrawKitException
{
    /**
     * Builds the exception with its static message.
     */
    public function __construct()
    {
        parent::__construct('Access denied.');
    }

    /**
     * {@inheritDoc}
     */
    public function errorCode(): string
    {
        return 'ACCESS_002';
    }

    /**
     * {@inheritDoc}
     */
    public function httpStatus(): int
    {
        return 403;
    }
}
