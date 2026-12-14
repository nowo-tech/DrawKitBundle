<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Infrastructure\Doctrine\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Nowo\DrawKitBundle\Infrastructure\Dbal\DbalDrawStore;

/**
 * Read-only mapping of `<prefix>draw_version` (contract section 8.1): one row per drawn version, digests only (never the
 * refs or the exclusions). Written through DBAL only ({@see DbalDrawStore}); XML twin in `Resources/config/doctrine`.
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'draw_version')]
#[ORM\UniqueConstraint(name: 'draw_version_idem_uniq', columns: ['draw_id', 'idempotency_key'])]
#[ORM\Index(name: 'draw_version_purge_idx', columns: ['status', 'superseded_at'])]
class DrawVersionRow
{
    /**
     * Mapping only; rows come from DBAL.
     */
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'draw_id', type: 'string', length: 36)]
        public readonly string $drawId,
        #[ORM\Id]
        #[ORM\Column(name: 'number', type: 'integer')]
        public readonly int $number,
        #[ORM\Column(name: 'participant_count', type: 'integer')]
        public readonly int $participantCount,
        #[ORM\Column(name: 'participants_digest', type: 'string', length: 64)]
        public readonly string $participantsDigest,
        #[ORM\Column(name: 'exclusions_digest', type: 'string', length: 64, nullable: true)]
        public readonly ?string $exclusionsDigest,
        #[ORM\Column(name: 'mode', type: 'string', length: 16)]
        public readonly string $mode,
        #[ORM\Column(name: 'algorithm', type: 'string', length: 16)]
        public readonly string $algorithm,
        #[ORM\Column(name: 'attempts', type: 'integer')]
        public readonly int $attempts,
        #[ORM\Column(name: 'inferable', type: 'boolean')]
        public readonly bool $inferable,
        #[ORM\Column(name: 'status', type: 'string', length: 16)]
        public readonly string $status,
        #[ORM\Column(name: 'drawn_by', type: 'string', length: 128)]
        public readonly string $drawnBy,
        #[ORM\Column(name: 'drawn_at', type: 'datetime_immutable')]
        public readonly DateTimeImmutable $drawnAt,
        #[ORM\Column(name: 'superseded_at', type: 'datetime_immutable', nullable: true)]
        public readonly ?DateTimeImmutable $supersededAt,
        #[ORM\Column(name: 'idempotency_key', type: 'string', length: 128, nullable: true)]
        public readonly ?string $idempotencyKey,
    ) {
    }
}
