<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Domain\Port;

/**
 * Generates draw ids and erased-participant suffixes: lowercase canonical UUIDs (v7 in production).
 */
interface IdGeneratorInterface
{
    /**
     * A new UUID string.
     */
    public function generate(): string;
}
