<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Domain\Exception;

/**
 * DRAW_001: fewer participants than \`limits.min_participants\` (2) or more than \`limits.max_participants\`.
 */
final class NotEnoughParticipantsException extends DrawKitException
{
    /**
     * Builds the exception with its static message.
     */
    public function __construct()
    {
        parent::__construct('A draw needs between the minimum and the maximum number of participants.');
    }

    /**
     * {@inheritDoc}
     */
    public function errorCode(): string
    {
        return 'DRAW_001';
    }

    /**
     * {@inheritDoc}
     */
    public function httpStatus(): int
    {
        return 422;
    }
}
