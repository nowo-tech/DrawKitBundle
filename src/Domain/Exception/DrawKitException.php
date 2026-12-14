<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Domain\Exception;

use RuntimeException;

/**
 * Base of every DrawKit failure (contract section 5.3). The message is static English text and never carries a
 * participant ref, a name or a pair; {@see errorCode()} is the stable code (`DRAW_00x`, `ACCESS_00x`) and
 * {@see messageKey()} the translation key in the `NowoDrawKitBundle` domain.
 */
abstract class DrawKitException extends RuntimeException
{
    /**
     * The stable error code.
     */
    abstract public function errorCode(): string;

    /**
     * The HTTP status a host maps the failure to (contract section 5.3).
     */
    abstract public function httpStatus(): int;

    /**
     * The translation key of the static message.
     */
    public function messageKey(): string
    {
        return 'draw_kit.error.' . $this->errorCode();
    }
}
