<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Tests\Fixtures;

use Nowo\DrawKitBundle\Domain\Audit\DrawAuditRecord;
use Nowo\DrawKitBundle\Domain\Port\DrawAuditSinkInterface;

/**
 * Keeps the audit records.
 */
final class RecordingAuditSink implements DrawAuditSinkInterface
{
    /** @var list<DrawAuditRecord> */
    public array $records = [];

    public function record(DrawAuditRecord $record): void
    {
        $this->records[] = $record;
    }

    /**
     * The actions recorded, in order.
     *
     * @return list<string>
     */
    public function actions(): array
    {
        $actions = [];
        foreach ($this->records as $record) {
            $actions[] = $record->action;
        }

        return $actions;
    }
}
