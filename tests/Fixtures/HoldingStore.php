<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Tests\Fixtures;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Nowo\DrawKitBundle\Domain\Draw\Draw;
use Nowo\DrawKitBundle\Domain\Draw\DrawVersion;
use Nowo\DrawKitBundle\Domain\Draw\StoredAssignment;
use Nowo\DrawKitBundle\Domain\Model\DrawId;
use Nowo\DrawKitBundle\Domain\Model\DrawScope;
use Nowo\DrawKitBundle\Domain\Model\ParticipantRef;
use Nowo\DrawKitBundle\Domain\Port\DrawStoreInterface;

/**
 * A store for the two-process race tests (QDA-5): after the step named `$holdAfter` (`insert`, `lock` or
 * `storeVersion`) it prints `HOLDING` and keeps its transaction open for `$holdMs`, so the other process runs into
 * its locks. With `$deadlockOn`, the first row lock also locks that other draw (a lock order the parent reverses).
 */
final class HoldingStore implements DrawStoreInterface
{
    /** Row locks taken so far (a replay locks again). */
    public int $locks = 0;

    public function __construct(
        private readonly DrawStoreInterface $inner,
        private readonly string $holdAfter,
        private readonly int $holdMs,
        private readonly ?Connection $connection = null,
        private readonly ?string $deadlockOn = null,
    ) {
    }

    public function find(DrawId $id): ?Draw
    {
        return $this->inner->find($id);
    }

    public function findByScope(DrawScope $scope): array
    {
        return $this->inner->findByScope($scope);
    }

    public function insert(Draw $draw, bool $onePerScope): bool
    {
        $inserted = $this->inner->insert($draw, $onePerScope);
        $this->hold('insert');

        return $inserted;
    }

    public function lock(DrawId $id): ?Draw
    {
        $draw = $this->inner->lock($id);
        ++$this->locks;
        if ($this->deadlockOn !== null && $this->locks === 1 && $this->connection instanceof Connection) {
            echo "LOCKED\n";
            flush();
            $this->connection->fetchOne('SELECT id FROM nowo_draw WHERE id = ? FOR UPDATE', [$this->deadlockOn]);
        }
        $this->hold('lock');

        return $draw;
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
        $this->hold('storeVersion');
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

    /**
     * Signals the parent and keeps the transaction open after the configured step.
     */
    private function hold(string $step): void
    {
        if ($step === $this->holdAfter && $this->holdMs > 0) {
            echo "HOLDING\n";
            flush();
            usleep($this->holdMs * 1000); // @phpstan-ignore frankenphp.hardening.noBlockingSleep (test child process only)
        }
    }
}
