<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Domain\Exception;

/**
 * DRAW_006: the expected version is not the current one (host mapping: 412 with If-Match).
 */
final class StaleDrawVersionException extends DrawKitException
{
    /**
     * Builds the exception with its static message.
     */
    public function __construct()
    {
        parent::__construct('The draw changed since it was read: reload it.');
    }

    /**
     * {@inheritDoc}
     */
    public function errorCode(): string
    {
        return 'DRAW_006';
    }

    /**
     * {@inheritDoc}
     */
    public function httpStatus(): int
    {
        return 412;
    }
}
