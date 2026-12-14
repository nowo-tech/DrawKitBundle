<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Domain\Port;

use Nowo\DrawKitBundle\Domain\Model\DrawScope;

/**
 * Whether a scope exists in the host (`scope_resolver`, optional). A draw is never configured for a scope the host
 * does not know (ACCESS_001). The default accepts every well-formed scope.
 */
interface DrawScopeResolverInterface
{
    /**
     * Whether the scope exists.
     */
    public function exists(DrawScope $scope): bool;
}
