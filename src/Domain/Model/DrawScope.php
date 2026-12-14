<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Domain\Model;

use Nowo\DrawKitBundle\Domain\Exception\InvalidValueException;
use Stringable;

use function preg_match;

/**
 * What a draw belongs to in the host (contract section 5.1): a kind (`\A[a-z][a-z0-9_]{0,31}\z`) and an id (1–128
 * bytes of exact text). First consumer app: `plan` + the plan UUID.
 */
final readonly class DrawScope implements Stringable
{
    /**
     * @throws InvalidValueException
     */
    public function __construct(public string $kind, public string $id)
    {
        if (preg_match('/\A[a-z][a-z0-9_]{0,31}\z/', $kind) !== 1) {
            throw new InvalidValueException('Invalid draw scope kind.');
        }
        ExactText::assert($id, 128, 'Invalid draw scope id.');
    }

    /**
     * Byte-exact equality.
     */
    public function equals(self $other): bool
    {
        return $this->kind === $other->kind && $this->id === $other->id;
    }

    /**
     * `kind:id`, for logs of the host (the bundle never logs it with a participant).
     */
    public function __toString(): string
    {
        return $this->kind . ':' . $this->id;
    }
}
