<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Domain\Exception;

/**
 * DRAW_002: the participant list or the exclusions are invalid (duplicate refs, an exclusion naming a non-participant,
 * a self-exclusion, too many exclusions, a participant the host's directory does not know). The message is a static
 * description chosen by the caller, never a ref.
 */
final class InvalidParticipantsException extends DrawKitException
{
    /**
     * @param string $rule static text naming the broken rule
     */
    public function __construct(string $rule = 'Invalid participants or exclusions.')
    {
        parent::__construct($rule);
    }

    /**
     * {@inheritDoc}
     */
    public function errorCode(): string
    {
        return 'DRAW_002';
    }

    /**
     * {@inheritDoc}
     */
    public function httpStatus(): int
    {
        return 422;
    }
}
