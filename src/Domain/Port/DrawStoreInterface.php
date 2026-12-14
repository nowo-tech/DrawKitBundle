<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Domain\Port;

use DateTimeImmutable;
use Nowo\DrawKitBundle\Domain\Draw\Draw;
use Nowo\DrawKitBundle\Domain\Draw\DrawVersion;
use Nowo\DrawKitBundle\Domain\Draw\StoredAssignment;
use Nowo\DrawKitBundle\Domain\Model\DrawId;
use Nowo\DrawKitBundle\Domain\Model\DrawScope;
use Nowo\DrawKitBundle\Domain\Model\ParticipantRef;

/**
 * Storage of draws, versions and assignments (contract section 8). Writes run inside the caller's write unit
 * ({@see WriteRunnerInterface}); {@see lock()} takes the row lock the run, the reveal and the erasure serialise on.
 */
interface DrawStoreInterface
{
    /**
     * The draw, or null.
     */
    public function find(DrawId $id): ?Draw;

    /**
     * The draws of a scope, oldest first.
     *
     * @return list<Draw>
     */
    public function findByScope(DrawScope $scope): array;

    /**
     * Inserts a new draw; false when `$onePerScope` and the scope already has one (unique key, no error raised).
     */
    public function insert(Draw $draw, bool $onePerScope): bool;

    /**
     * Reads the draw with a row lock held until the end of the transaction (`FOR UPDATE`), or null.
     */
    public function lock(DrawId $id): ?Draw;

    /**
     * Writes the draw's metadata (mode, budget, date, row version, updated at).
     */
    public function updateMetadata(Draw $draw): void;

    /**
     * A version of the draw, or null.
     */
    public function findVersion(DrawId $id, int $number): ?DrawVersion;

    /**
     * The version a run with this idempotency key stored, or null.
     */
    public function findVersionByIdempotencyKey(DrawId $id, string $key): ?DrawVersion;

    /**
     * Supersedes the current version, inserts `$version` with its rows and makes it current (one write unit).
     *
     * @param list<array{0: ParticipantRef, 1: string}> $rows giver and stored recipient of every assignment
     */
    public function storeVersion(DrawVersion $version, array $rows): void;

    /**
     * The giver's row in a version, or null.
     */
    public function findAssignment(DrawId $id, int $version, ParticipantRef $giver): ?StoredAssignment;

    /**
     * Sets `revealed_at` when still empty; true when this call set it.
     */
    public function markRevealed(DrawId $id, int $version, ParticipantRef $giver, DateTimeImmutable $at): bool;

    /**
     * How many givers of the version have revealed.
     */
    public function countRevealed(DrawId $id, int $version): int;

    /**
     * The rows of one version (or of every version when null), by version then giver bytes.
     *
     * @return list<StoredAssignment>
     */
    public function assignments(DrawId $id, ?int $version = null): array;

    /**
     * The draws in which the participant gives, in any version.
     *
     * @return list<DrawId>
     */
    public function drawsWithGiver(ParticipantRef $giver): array;

    /**
     * Rewrites one row's giver and stored recipient.
     */
    public function rewriteAssignment(StoredAssignment $row, ParticipantRef $giver, string $storedRecipient): void;

    /**
     * Replaces an actor value in the draw's `created_by` and its versions' `drawn_by`; returns the rows changed.
     */
    public function replaceActor(DrawId $id, string $from, string $to): int;

    /**
     * The draws whose `created_by` or one of whose versions' `drawn_by` is `$actor` (exact bytes), in id order.
     *
     * @return list<DrawId>
     */
    public function drawsWithActor(string $actor): array;

    /**
     * Every version of a draw, by number.
     *
     * @return list<DrawVersion>
     */
    public function versions(DrawId $id): array;

    /**
     * Replaces the stored digests of a version (after an erasure; null when it cannot be recomputed).
     */
    public function rewriteVersionDigests(DrawId $id, int $number, string $participantsDigest, ?string $exclusionsDigest): void;

    /**
     * The current-version rows in which the participant gives, with their draw.
     *
     * @return list<array{0: Draw, 1: StoredAssignment}>
     */
    public function currentAssignmentsOf(ParticipantRef $giver): array;

    /**
     * Deletes every draw of the scope with its versions and rows; returns the draws deleted.
     */
    public function deleteScope(DrawScope $scope): int;

    /**
     * Deletes up to `$limit` superseded versions (with their rows) superseded before `$before`; returns how many.
     */
    public function purgeSuperseded(DateTimeImmutable $before, int $limit): int;
}
