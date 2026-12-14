<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Tests\Fixtures;

use DateTimeImmutable;
use Nowo\DrawKitBundle\Domain\Draw\Draw;
use Nowo\DrawKitBundle\Domain\Draw\DrawVersion;
use Nowo\DrawKitBundle\Domain\Draw\StoredAssignment;
use Nowo\DrawKitBundle\Domain\Model\DrawId;
use Nowo\DrawKitBundle\Domain\Model\DrawScope;
use Nowo\DrawKitBundle\Domain\Model\ParticipantRef;
use Nowo\DrawKitBundle\Domain\Port\DrawStoreInterface;

/**
 * A store that loses races: the first scope lookup sees nothing and the insert loses to the unique key (the winner is
 * found afterwards, or never with `vanish`), or every row lock finds the draw gone (`lockNothing`), or every read by id does (`findNothing`).
 */
final class RacingStore implements DrawStoreInterface
{
    private bool $looked = false;

    public function __construct(private readonly DrawStoreInterface $inner, private readonly bool $vanish = false, private readonly bool $lockNothing = false, private readonly bool $findNothing = false)
    {
    }

    public function find(DrawId $id): ?Draw
    {
        return $this->findNothing ? null : $this->inner->find($id);
    }

    public function findByScope(DrawScope $scope): array
    {
        if ($this->lockNothing) {
            return $this->inner->findByScope($scope);
        }
        if ($this->vanish || !$this->looked) {
            $this->looked = true;

            return [];
        }

        return $this->inner->findByScope($scope);
    }

    public function insert(Draw $draw, bool $onePerScope): bool
    {
        return false;
    }

    public function lock(DrawId $id): ?Draw
    {
        return $this->lockNothing ? null : $this->inner->lock($id);
    }

    public function updateMetadata(Draw $draw): void
    {
        $this->inner->updateMetadata($draw);
    }

    public function findVersion(DrawId $id, int $number): ?DrawVersion
    {
        return $this->inner->findVersion($id, $number);
    }

    public function findVersionByIdempotencyKey(DrawId $id, string $key): ?DrawVersion
    {
        return $this->inner->findVersionByIdempotencyKey($id, $key);
    }

    public function storeVersion(DrawVersion $version, array $rows): void
    {
        $this->inner->storeVersion($version, $rows);
    }

    public function findAssignment(DrawId $id, int $version, ParticipantRef $giver): ?StoredAssignment
    {
        return $this->inner->findAssignment($id, $version, $giver);
    }

    public function markRevealed(DrawId $id, int $version, ParticipantRef $giver, DateTimeImmutable $at): bool
    {
        return $this->inner->markRevealed($id, $version, $giver, $at);
    }

    public function countRevealed(DrawId $id, int $version): int
    {
        return $this->inner->countRevealed($id, $version);
    }

    public function assignments(DrawId $id, ?int $version = null): array
    {
        return $this->inner->assignments($id, $version);
    }

    public function drawsWithGiver(ParticipantRef $giver): array
    {
        return $this->inner->drawsWithGiver($giver);
    }

    public function rewriteAssignment(StoredAssignment $row, ParticipantRef $giver, string $storedRecipient): void
    {
        $this->inner->rewriteAssignment($row, $giver, $storedRecipient);
    }

    public function replaceActor(DrawId $id, string $from, string $to): int
    {
        return $this->inner->replaceActor($id, $from, $to);
    }

    public function drawsWithActor(string $actor): array
    {
        return $this->inner->drawsWithActor($actor);
    }

    public function versions(DrawId $id): array
    {
        return $this->inner->versions($id);
    }

    public function rewriteVersionDigests(DrawId $id, int $number, string $participantsDigest, ?string $exclusionsDigest): void
    {
        $this->inner->rewriteVersionDigests($id, $number, $participantsDigest, $exclusionsDigest);
    }

    public function currentAssignmentsOf(ParticipantRef $giver): array
    {
        return $this->inner->currentAssignmentsOf($giver);
    }

    public function deleteScope(DrawScope $scope): int
    {
        return $this->inner->deleteScope($scope);
    }

    public function purgeSuperseded(DateTimeImmutable $before, int $limit): int
    {
        return $this->inner->purgeSuperseded($before, $limit);
    }
}
