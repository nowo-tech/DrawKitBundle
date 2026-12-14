<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Tests\Fixtures;

use Nowo\DrawKitBundle\Domain\Port\RandomSourceInterface;

use function count;

/**
 * Plays a prefix of choices, then the smallest value, recording each call's range (choice relative to `$min`).
 */
final class EnumeratingRandomSource implements RandomSourceInterface
{
    /** @var list<int> */
    public array $choices = [];

    /** @var list<int> */
    public array $ranges = [];

    /**
     * @param list<int> $prefix
     */
    public function __construct(private readonly array $prefix)
    {
    }

    public function int(int $min, int $max): int
    {
        $choice          = $this->prefix[count($this->choices)] ?? 0;
        $this->choices[] = $choice;
        $this->ranges[]  = $max - $min + 1;

        return $min + $choice;
    }

    public function isCryptographicallySecure(): bool
    {
        return false;
    }
}
