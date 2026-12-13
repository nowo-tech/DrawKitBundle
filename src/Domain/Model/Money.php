<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Domain\Model;

use Nowo\DrawKitBundle\Domain\Exception\InvalidValueException;

use function preg_match;

/**
 * The budget label of a draw (contract section 5.1): minor units 0..10^12 and an ISO 4217 code. Metadata only: the
 * bundle never handles money.
 */
final readonly class Money
{
    /** Largest amount in minor units. */
    public const MAX_MINOR = 1_000_000_000_000;

    /**
     * @throws InvalidValueException
     */
    public function __construct(public int $minor, public string $currency)
    {
        if ($minor < 0 || $minor > self::MAX_MINOR) {
            throw new InvalidValueException('Invalid budget amount.');
        }
        if (preg_match('/\A[A-Z]{3}\z/', $currency) !== 1) {
            throw new InvalidValueException('Invalid budget currency.');
        }
    }
}
