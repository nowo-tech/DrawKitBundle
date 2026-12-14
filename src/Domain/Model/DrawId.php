<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Domain\Model;

use Nowo\DrawKitBundle\Domain\Exception\InvalidValueException;
use Stringable;

use function preg_match;

/**
 * The id of a draw: a lowercase canonical UUID (v7 when the bundle creates it).
 */
final readonly class DrawId implements Stringable
{
    /**
     * @throws InvalidValueException
     */
    public function __construct(public string $value)
    {
        if (preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/', $value) !== 1) {
            throw new InvalidValueException('Invalid draw id.');
        }
    }

    /**
     * Byte-exact equality.
     */
    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    /**
     * The raw value.
     */
    public function __toString(): string
    {
        return $this->value;
    }
}
