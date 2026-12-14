<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Domain\Draw;

use DateTimeImmutable;
use Nowo\DrawKitBundle\Domain\Model\DrawId;
use Nowo\DrawKitBundle\Domain\Model\DrawScope;

/**
 * One entry of a person's data export as an organizer (QDA-2): a draw they created or drew a version of. Metadata
 * only, never a pair.
 */
final readonly class OrganizedDrawData
{
    /**
     * Builds the entry.
     *
     * @param list<int> $versionsDrawn the versions they drew
     */
    public function __construct(
        public DrawId $drawId,
        public DrawScope $scope,
        public bool $created,
        public DateTimeImmutable $createdAt,
        public array $versionsDrawn,
    ) {
    }
}
