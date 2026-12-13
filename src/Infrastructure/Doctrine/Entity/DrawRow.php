<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Infrastructure\Doctrine\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Nowo\DrawKitBundle\Infrastructure\Dbal\DbalDrawStore;

/**
 * Read-only mapping of `<prefix>draw` (contract section 8.1) for the host's schema tool, migrations and drift gate.
 * Written through DBAL only ({@see DbalDrawStore}); XML twin in `Resources/config/doctrine`. `scope_slot` is empty for
 * every draw of a scope when `one_per_scope` is on (the unique key then allows one draw), else the draw id.
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'draw')]
#[ORM\UniqueConstraint(name: 'draw_scope_uniq', columns: ['scope_kind', 'scope_id', 'scope_slot'])]
class DrawRow
{
    /**
     * Mapping only; rows come from DBAL.
     */
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'id', type: 'string', length: 36)]
        public readonly string $id,
        #[ORM\Column(name: 'scope_kind', type: 'string', length: 32)]
        public readonly string $scopeKind,
        #[ORM\Column(name: 'scope_id', type: 'string', length: 128)]
        public readonly string $scopeId,
        #[ORM\Column(name: 'scope_slot', type: 'string', length: 36)]
        public readonly string $scopeSlot,
        #[ORM\Column(name: 'mode', type: 'string', length: 16)]
        public readonly string $mode,
        #[ORM\Column(name: 'budget_minor', type: 'bigint', nullable: true)]
        public readonly int|string|null $budgetMinor,
        #[ORM\Column(name: 'budget_currency', type: 'string', length: 3, nullable: true)]
        public readonly ?string $budgetCurrency,
        #[ORM\Column(name: 'exchange_date', type: 'date_immutable', nullable: true)]
        public readonly ?DateTimeImmutable $exchangeDate,
        #[ORM\Column(name: 'current_version', type: 'integer')]
        public readonly int $currentVersion,
        #[ORM\Column(name: 'row_version', type: 'integer')]
        public readonly int $rowVersion,
        #[ORM\Column(name: 'created_by', type: 'string', length: 128)]
        public readonly string $createdBy,
        #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
        public readonly DateTimeImmutable $createdAt,
        #[ORM\Column(name: 'updated_at', type: 'datetime_immutable')]
        public readonly DateTimeImmutable $updatedAt,
    ) {
    }
}
