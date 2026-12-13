<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Infrastructure\Support;

use Nowo\DrawKitBundle\Domain\Port\IdGeneratorInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Draw ids and erased-participant suffixes: UUID v7 (time-ordered, random tail from the CSPRNG).
 */
final readonly class UuidV7IdGenerator implements IdGeneratorInterface
{
    /**
     * {@inheritDoc}
     */
    public function generate(): string
    {
        return Uuid::v7()->toRfc4122();
    }
}
