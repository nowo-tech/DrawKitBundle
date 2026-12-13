<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Domain\Model;

use DateTimeImmutable;
use Nowo\DrawKitBundle\Domain\Exception\InvalidValueException;
use Stringable;

use function preg_match;

/**
 * The exchange day of a draw (contract section 5.1): a `Y-m-d` calendar date, no time, no zone.
 */
final readonly class ExchangeDate implements Stringable
{
    /**
     * @throws InvalidValueException
     */
    public function __construct(public string $value)
    {
        $parsed = preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $value) === 1 ? DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;
        if ($parsed === false || $parsed->format('Y-m-d') !== $value) {
            throw new InvalidValueException('Invalid exchange date.');
        }
    }

    /**
     * The `Y-m-d` value.
     */
    public function __toString(): string
    {
        return $this->value;
    }
}
