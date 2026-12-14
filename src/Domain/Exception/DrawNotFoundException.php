<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Domain\Exception;

/**
 * ACCESS_001: no draw with that id (or the scope is unknown to the host): hidden.
 */
final class DrawNotFoundException extends DrawKitException
{
    /**
     * Builds the exception with its static message.
     */
    public function __construct()
    {
        parent::__construct('Draw not found.');
    }

    /**
     * {@inheritDoc}
     */
    public function errorCode(): string
    {
        return 'ACCESS_001';
    }

    /**
     * {@inheritDoc}
     */
    public function httpStatus(): int
    {
        return 404;
    }
}
