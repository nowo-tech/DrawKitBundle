<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Domain\Model;

use Nowo\DrawKitBundle\Domain\Exception\InvalidValueException;
use Stringable;

/**
 * Who runs an operation (contract section 5.1): the host's actor id, 1–128 bytes of exact text. {@see SYSTEM} is the
 * console operator.
 */
final readonly class ActorRef implements Stringable
{
    /** The console actor. */
    public const SYSTEM = 'system';

    /**
     * @throws InvalidValueException
     */
    public function __construct(public string $value)
    {
        ExactText::assert($value, 128, 'Invalid actor reference.');
    }

    /**
     * The console actor.
     */
    public static function system(): self
    {
        return new self(self::SYSTEM);
    }

    /**
     * Byte-for-byte equality (REQ-SEC-006).
     */
    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    /**
     * Whether this is the console actor.
     */
    public function isSystem(): bool
    {
        return $this->value === self::SYSTEM;
    }

    /**
     * The raw value.
     */
    public function __toString(): string
    {
        return $this->value;
    }
}
