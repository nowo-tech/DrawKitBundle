<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Domain\Draw;

use DateTimeImmutable;
use Nowo\DrawKitBundle\Domain\Model\ActorRef;
use Nowo\DrawKitBundle\Domain\Model\DrawId;

/**
 * One drawn result of a draw (contract section 5.2): counts, digests (never the refs or the exclusions themselves),
 * algorithm, attempts and status. Its assignments are stored beside it.
 */
final readonly class DrawVersion
{
    /**
     * Builds the snapshot.
     *
     * @param string $participantsDigest HMAC-SHA-256 (hex) of the sorted participant refs
     * @param string|null $exclusionsDigest HMAC-SHA-256 (hex) of the sorted directed exclusions; null once a participant
     *                                      was erased (the exclusions are not stored, so it cannot be recomputed)
     * @param bool $inferable whether everybody can deduce the whole draw or a pair of it (n ≤ 3, or a forced pair)
     */
    public function __construct(
        public DrawId $drawId,
        public int $number,
        public int $participantCount,
        public string $participantsDigest,
        public ?string $exclusionsDigest,
        public DrawMode $mode,
        public DrawAlgorithm $algorithm,
        public int $attempts,
        public bool $inferable,
        public DrawVersionStatus $status,
        public ActorRef $drawnBy,
        public DateTimeImmutable $drawnAt,
        public ?DateTimeImmutable $supersededAt = null,
        public ?string $idempotencyKey = null,
    ) {
    }

    /**
     * Whether everybody can deduce the whole draw (two or three participants) or one of its pairs (exclusions that
     * force a pair), as decided when the version was drawn (QDA-1).
     */
    public function isInferable(): bool
    {
        return $this->inferable;
    }
}
