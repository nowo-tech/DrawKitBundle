<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Infrastructure\Symfony\DependencyInjection\Compiler;

use Nowo\AuditKitBundle\ActionLog\ActionLogRecorderInterface;
use Nowo\DrawKitBundle\Bridge\AuditKit\AuditKitDrawAuditSink;
use Nowo\DrawKitBundle\Domain\Port\DrawAuditSinkInterface;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Switches the audit sink to the AuditKit bridge when it was registered (`audit.auditkit`, no `audit.sink`) and the
 * AuditKit recorder service really exists (package installed but bundle not registered: the log sink stays).
 */
final class AuditSinkPass implements CompilerPassInterface
{
    /**
     * {@inheritDoc}
     */
    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(AuditKitDrawAuditSink::class)) {
            return;
        }
        if ($container->has(ActionLogRecorderInterface::class)) {
            $container->setAlias(DrawAuditSinkInterface::class, AuditKitDrawAuditSink::class);

            return;
        }
        $container->removeDefinition(AuditKitDrawAuditSink::class);
    }
}
