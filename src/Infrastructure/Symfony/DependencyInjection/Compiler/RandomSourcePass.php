<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Infrastructure\Symfony\DependencyInjection\Compiler;

use Nowo\DrawKitBundle\Infrastructure\Symfony\DependencyInjection\Requirement;
use Nowo\DrawKitBundle\Infrastructure\Symfony\DependencyInjection\ServiceDefinitions;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;

/**
 * Refuses a replacement random source outside `kernel.environment = test` (contract section 6.1): production always
 * draws with `random_int()`, so a seeded or predictable source can never reach a real draw.
 */
final class RandomSourcePass implements CompilerPassInterface
{
    /**
     * {@inheritDoc}
     *
     * @throws InvalidArgumentException
     */
    public function process(ContainerBuilder $container): void
    {
        $source      = $container->hasParameter(ServiceDefinitions::RANDOM_SOURCE) ? $container->getParameter(ServiceDefinitions::RANDOM_SOURCE) : null;
        $environment = $container->hasParameter('kernel.environment') ? $container->getParameter('kernel.environment') : null;
        Requirement::check($source === null || $environment === 'test', 'nowo_draw_kit.random_source is for tests only (kernel.environment test): production draws use random_int().');
    }
}
