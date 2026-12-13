<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Infrastructure\Doctrine\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Nowo\DrawKitBundle\Infrastructure\Dbal\DbalDrawStore;

/**
 * Read-only mapping of `<prefix>draw_assignment` (contract section 8.1): one row per giver and version (primary key)
 * and one per recipient and version (unique key). `recipient_ref` holds the plain ref or the cipher's sealed value.
 * Written through DBAL only ({@see DbalDrawStore}); XML twin in `Resources/config/doctrine`.
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'draw_assignment')]
#[ORM\UniqueConstraint(name: 'draw_assignment_recipient_uniq', columns: ['draw_id', 'version', 'recipient_ref'])]
#[ORM\Index(name: 'draw_assignment_giver_idx', columns: ['giver_ref'])]
class DrawAssignmentRow
{
    /**
     * Mapping only; rows come from DBAL.
     */
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'draw_id', type: 'string', length: 36)]
        public readonly string $drawId,
        #[ORM\Id]
        #[ORM\Column(name: 'version', type: 'integer')]
        public readonly int $version,
        #[ORM\Id]
        #[ORM\Column(name: 'giver_ref', type: 'string', length: 128)]
        public readonly string $giverRef,
        #[ORM\Column(name: 'recipient_ref', type: 'string', length: 255)]
        public readonly string $recipientRef,
        #[ORM\Column(name: 'revealed_at', type: 'datetime_immutable', nullable: true)]
        public readonly ?DateTimeImmutable $revealedAt,
    ) {
    }
}
