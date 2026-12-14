<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Domain\Draw;

/**
 * How a version was drawn (contract section 6.3): rejection sampling, or the exact dynamic-programming sampler after
 * the attempts ran out.
 */
enum DrawAlgorithm: string
{
    case Rejection = 'rejection';
    case ExactDp   = 'exact_dp';
}
