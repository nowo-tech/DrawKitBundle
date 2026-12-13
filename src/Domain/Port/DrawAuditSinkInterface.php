<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Domain\Port;

use Nowo\DrawKitBundle\Domain\Audit\DrawAuditRecord;

/**
 * Where audit records go (contract section 10): the PSR-3 sink by default, AuditKit's action log when installed, or a
 * host service (`audit.sink`). Called after commit.
 */
interface DrawAuditSinkInterface
{
    /**
     * Records one entry.
     */
    public function record(DrawAuditRecord $record): void;
}
