<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Tests\Fixtures;

use Nowo\DrawKitBundle\Domain\Port\IdGeneratorInterface;

use function sprintf;

/**
 * Ordered UUID-shaped ids: 01936f2a-0000-7000-8000-000000000001, ….
 */
final class SequentialIds implements IdGeneratorInterface
{
    private int $next = 0;

    public function generate(): string
    {
        return sprintf('01936f2a-0000-7000-8000-%012d', ++$this->next);
    }
}
