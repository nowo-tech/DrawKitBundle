<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Domain\Draw;

use DateTimeImmutable;
use Nowo\DrawKitBundle\Domain\Model\ActorRef;
use Nowo\DrawKitBundle\Domain\Model\DrawId;
use Nowo\DrawKitBundle\Domain\Model\DrawScope;
use Nowo\DrawKitBundle\Domain\Model\ExchangeDate;
use Nowo\DrawKitBundle\Domain\Model\Money;

/**
 * A draw (contract section 5.2): scope, metadata (budget label, exchange date, mode) and the current version number
 * (0 = configured, never drawn). An immutable snapshot of the stored row.
 */
final readonly class Draw
{
    /**
     * Builds the snapshot.
     */
    public function __construct(
        public DrawId $id,
        public DrawScope $scope,
        public DrawMode $mode,
        public ?Money $budget,
        public ?ExchangeDate $date,
        public int $currentVersion,
        public int $rowVersion,
        public ActorRef $createdBy,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {
    }

    /**
     * Whether a result exists.
     */
    public function isDrawn(): bool
    {
        return $this->currentVersion > 0;
    }

    /**
     * The access subject of this draw.
     */
    public function subject(): DrawSubject
    {
        return new DrawSubject($this->scope, $this->id);
    }

    /**
     * A copy with new metadata (same id, scope, versions).
     */
    public function withMetadata(DrawMode $mode, ?Money $budget, ?ExchangeDate $date, DateTimeImmutable $updatedAt): self
    {
        return new self($this->id, $this->scope, $mode, $budget, $date, $this->currentVersion, $this->rowVersion + 1, $this->createdBy, $this->createdAt, $updatedAt);
    }
}
