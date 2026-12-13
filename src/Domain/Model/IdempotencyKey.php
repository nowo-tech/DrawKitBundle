<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Domain\Model;

use Nowo\DrawKitBundle\Domain\Exception\InvalidValueException;

/**
 * A client idempotency key of a run (contract section 8.2): 1–128 bytes of exact text. A retried call with the same key
 * returns the stored result instead of drawing again.
 */
final readonly class IdempotencyKey
{
    /**
     * @throws InvalidValueException
     */
    public function __construct(public string $value)
    {
        ExactText::assert($value, 128, 'Invalid idempotency key.');
    }
}
