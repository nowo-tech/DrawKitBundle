<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Infrastructure\Support;

use Nowo\DrawKitBundle\Domain\Model\DrawScope;
use Nowo\DrawKitBundle\Domain\Port\DrawScopeResolverInterface;

/**
 * The default scope resolver: every well-formed scope exists (the access checker still decides who may configure it).
 */
final readonly class AnyScopeResolver implements DrawScopeResolverInterface
{
    /**
     * {@inheritDoc}
     */
    public function exists(DrawScope $scope): bool
    {
        return true;
    }
}
