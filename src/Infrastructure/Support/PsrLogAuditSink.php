<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Infrastructure\Support;

use Nowo\DrawKitBundle\Domain\Audit\DrawAuditRecord;
use Nowo\DrawKitBundle\Domain\Port\DrawAuditSinkInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;

/**
 * The default audit sink (contract section 10): one log record on the `draw_kit` channel at `audit.log_level`
 * (default `notice`) with the record's flat context (ids, versions, counts, digests: never a pair).
 */
final readonly class PsrLogAuditSink implements DrawAuditSinkInterface
{
    /**
     * @param string $level a PSR-3 level
     */
    public function __construct(private ?LoggerInterface $logger, private string $level = LogLevel::NOTICE)
    {
    }

    /**
     * {@inheritDoc}
     */
    public function record(DrawAuditRecord $record): void
    {
        $this->logger?->log($this->level, 'Draw kit {action} by {actor}.', $record->toArray());
    }
}
