<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Domain\Model;

use Nowo\DrawKitBundle\Domain\Exception\InvalidValueException;
use Stringable;

use function str_starts_with;

/**
 * An opaque host reference of a participant (contract section 5.1): 1–128 bytes of exact text, compared with `===`.
 * The host decides what it means (first consumer app: an account or membership UUID) and resolves display names itself.
 */
final readonly class ParticipantRef implements Stringable
{
    /** Maximum length in bytes. */
    public const MAX_BYTES = 128;

    /**
     * @throws InvalidValueException
     */
    public function __construct(public string $value)
    {
        ExactText::assert($value, self::MAX_BYTES, 'Invalid participant reference.');
    }

    /**
     * Byte-exact equality.
     */
    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    /**
     * Whether this is the placeholder of an erased participant (`erased:<uuid>`, contract section 12).
     */
    public function isErased(): bool
    {
        return str_starts_with($this->value, 'erased:');
    }

    /**
     * The raw value.
     */
    public function __toString(): string
    {
        return $this->value;
    }
}
