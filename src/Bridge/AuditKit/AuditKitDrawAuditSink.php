<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Bridge\AuditKit;

use Nowo\AuditKitBundle\ActionLog\ActionLogRecorderInterface;
use Nowo\DrawKitBundle\Domain\Audit\DrawAuditRecord;
use Nowo\DrawKitBundle\Domain\Port\DrawAuditSinkInterface;

/**
 * Records draw audit entries in AuditKit's action log (`audit.auditkit`, contract section 10): action
 * `draw_kit.<configure|run|redo|view_all|forget|forget_actor|forget_scope|purge>`, `kind:id` of the scope as AuditKit scope, the
 * record's flat context (ids, counts, digests: never a pair). Called after commit, outside any bundle write unit;
 * AuditKit's recorder persists and flushes its own row.
 */
final readonly class AuditKitDrawAuditSink implements DrawAuditSinkInterface
{
    /**
     * Builds the sink.
     */
    public function __construct(private ActionLogRecorderInterface $recorder)
    {
    }

    /**
     * {@inheritDoc}
     */
    public function record(DrawAuditRecord $record): void
    {
        $this->recorder->recordAndFlush('draw_kit.' . $record->action, null, null, $record->toArray(), $record->scope?->__toString());
    }
}
