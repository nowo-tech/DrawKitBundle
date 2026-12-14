<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Infrastructure\Dbal;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use LengthException;
use Nowo\DrawKitBundle\Domain\Draw\Draw;
use Nowo\DrawKitBundle\Domain\Draw\DrawAlgorithm;
use Nowo\DrawKitBundle\Domain\Draw\DrawMode;
use Nowo\DrawKitBundle\Domain\Draw\DrawVersion;
use Nowo\DrawKitBundle\Domain\Draw\DrawVersionStatus;
use Nowo\DrawKitBundle\Domain\Draw\StoredAssignment;
use Nowo\DrawKitBundle\Domain\Model\ActorRef;
use Nowo\DrawKitBundle\Domain\Model\DrawId;
use Nowo\DrawKitBundle\Domain\Model\DrawScope;
use Nowo\DrawKitBundle\Domain\Model\ExchangeDate;
use Nowo\DrawKitBundle\Domain\Model\Money;
use Nowo\DrawKitBundle\Domain\Model\ParticipantRef;
use Nowo\DrawKitBundle\Domain\Port\DrawStoreInterface;

use function array_chunk;
use function array_fill;
use function count;
use function implode;
use function is_numeric;
use function is_string;
use function sprintf;
use function strlen;
use function substr;

/**
 * The DBAL store of draws, versions and assignments (contract section 8.1). Every statement runs on the bundle's
 * connection, inside the caller's write unit for writes; the host's entity manager is never touched. The draw row is
 * the lock of a run, a reveal and an erasure (`FOR UPDATE`; SQLite serialises writers by itself). Unique keys make
 * "one draw per scope", "one assignment per giver and version" and "one giver per recipient and version" database
 * invariants. Stateless.
 */
final readonly class DbalDrawStore implements DrawStoreInterface
{
    /** Assignment rows per multi-row insert. */
    private const INSERT_CHUNK = 150;

    /** Longest stored recipient (a sealed value of the cipher included). */
    private const MAX_STORED_RECIPIENT = 255;

    /** Columns of a draw row. */
    private const DRAW_COLUMNS = 'id, scope_kind, scope_id, mode, budget_minor, budget_currency, exchange_date, current_version, row_version, created_by, created_at, updated_at';

    /** Columns of a version row. */
    private const VERSION_COLUMNS = 'draw_id, number, participant_count, participants_digest, exclusions_digest, mode, algorithm, attempts, status, drawn_by, drawn_at, superseded_at, idempotency_key, inferable';

    /**
     * Builds the store.
     */
    public function __construct(private Connection $connection, private TableNames $tables)
    {
    }

    /**
     * {@inheritDoc}
     */
    public function find(DrawId $id): ?Draw
    {
        $row = $this->connection->fetchAssociative(sprintf('SELECT %s FROM %s WHERE id = ?', self::DRAW_COLUMNS, $this->tables->draw()), [$id->value]);

        return $row === false ? null : $this->draw($row);
    }

    /**
     * {@inheritDoc}
     */
    public function findByScope(DrawScope $scope): array
    {
        $draws = [];
        foreach ($this->connection->fetchAllAssociative(sprintf('SELECT %s FROM %s WHERE scope_kind = ? AND scope_id = ? ORDER BY created_at, id', self::DRAW_COLUMNS, $this->tables->draw()), [$scope->kind, $scope->id]) as $row) {
            // Exact re-check in PHP before hydrating (QDA-6): a looser collation must never match a look-alike.
            if (($row['scope_kind'] ?? null) === $scope->kind && ($row['scope_id'] ?? null) === $scope->id) {
                $draws[] = $this->draw($row);
            }
        }

        return $draws;
    }

    /**
     * {@inheritDoc}
     */
    public function insert(Draw $draw, bool $onePerScope): bool
    {
        $row = [
            'id'         => $draw->id->value,
            'scope_kind' => $draw->scope->kind,
            'scope_id'   => $draw->scope->id,
            // One draw per scope: every draw of the scope takes the same slot, so the unique key refuses a second one.
            'scope_slot'      => $onePerScope ? '' : $draw->id->value,
            'mode'            => $draw->mode->value,
            'budget_minor'    => $draw->budget?->minor,
            'budget_currency' => $draw->budget?->currency,
            'exchange_date'   => $draw->date?->value,
            'current_version' => $draw->currentVersion,
            'row_version'     => $draw->rowVersion,
            'created_by'      => $draw->createdBy->value,
            'created_at'      => self::format($draw->createdAt),
            'updated_at'      => self::format($draw->updatedAt),
        ];

        return DbalSql::insertIgnore($this->connection, $this->tables->draw(), $row, ['scope_kind', 'scope_id', 'scope_slot']) === 1;
    }

    /**
     * {@inheritDoc}
     */
    public function lock(DrawId $id): ?Draw
    {
        $suffix = $this->connection->getDatabasePlatform() instanceof SQLitePlatform ? '' : ' FOR UPDATE';
        $row    = $this->connection->fetchAssociative(sprintf('SELECT %s FROM %s WHERE id = ?%s', self::DRAW_COLUMNS, $this->tables->draw(), $suffix), [$id->value]);

        return $row === false ? null : $this->draw($row);
    }

    /**
     * {@inheritDoc}
     */
    public function updateMetadata(Draw $draw): void
    {
        $this->connection->executeStatement(
            sprintf('UPDATE %s SET mode = ?, budget_minor = ?, budget_currency = ?, exchange_date = ?, row_version = ?, updated_at = ? WHERE id = ?', $this->tables->draw()),
            [$draw->mode->value, $draw->budget?->minor, $draw->budget?->currency, $draw->date?->value, $draw->rowVersion, self::format($draw->updatedAt), $draw->id->value],
        );
    }

    /**
     * {@inheritDoc}
     */
    public function findVersion(DrawId $id, int $number): ?DrawVersion
    {
        $row = $this->connection->fetchAssociative(sprintf('SELECT %s FROM %s WHERE draw_id = ? AND number = ?', self::VERSION_COLUMNS, $this->tables->version()), [$id->value, $number], [ParameterType::STRING, ParameterType::INTEGER]);

        return $row === false ? null : $this->version($row);
    }

    /**
     * {@inheritDoc}
     */
    public function findVersionByIdempotencyKey(DrawId $id, string $key): ?DrawVersion
    {
        $row = $this->connection->fetchAssociative(sprintf('SELECT %s FROM %s WHERE draw_id = ? AND idempotency_key = ?', self::VERSION_COLUMNS, $this->tables->version()), [$id->value, $key]);

        return $row !== false && ($row['idempotency_key'] ?? null) === $key ? $this->version($row) : null;
    }

    /**
     * {@inheritDoc}
     */
    public function storeVersion(DrawVersion $version, array $rows): void
    {
        $drawnAt = self::format($version->drawnAt);
        $this->connection->executeStatement(
            sprintf("UPDATE %s SET status = 'superseded', superseded_at = ? WHERE draw_id = ? AND status = 'current'", $this->tables->version()),
            [$drawnAt, $version->drawId->value],
        );
        $this->connection->insert($this->tables->version(), [
            'draw_id'             => $version->drawId->value,
            'number'              => $version->number,
            'participant_count'   => $version->participantCount,
            'participants_digest' => $version->participantsDigest,
            'exclusions_digest'   => $version->exclusionsDigest,
            'mode'                => $version->mode->value,
            'algorithm'           => $version->algorithm->value,
            'attempts'            => $version->attempts,
            'inferable'           => $version->inferable,
            'status'              => DrawVersionStatus::Current->value,
            'drawn_by'            => $version->drawnBy->value,
            'drawn_at'            => $drawnAt,
            'superseded_at'       => null,
            'idempotency_key'     => $version->idempotencyKey,
        ], ['number' => ParameterType::INTEGER, 'participant_count' => ParameterType::INTEGER, 'attempts' => ParameterType::INTEGER, 'inferable' => ParameterType::BOOLEAN]);
        foreach (array_chunk($rows, self::INSERT_CHUNK) as $chunk) {
            $values = [];
            $types  = [];
            foreach ($chunk as [$giver, $recipient]) {
                self::assertStoredRecipient($recipient);
                $values[] = $version->drawId->value;
                $values[] = $version->number;
                $values[] = $giver->value;
                $values[] = $recipient;
                $types[]  = ParameterType::STRING;
                $types[]  = ParameterType::INTEGER;
                $types[]  = ParameterType::STRING;
                $types[]  = ParameterType::STRING;
            }
            $this->connection->executeStatement(
                sprintf('INSERT INTO %s (draw_id, version, giver_ref, recipient_ref) VALUES %s', $this->tables->assignment(), implode(', ', array_fill(0, count($chunk), '(?, ?, ?, ?)'))),
                $values,
                $types,
            );
        }
        $this->connection->executeStatement(
            sprintf('UPDATE %s SET current_version = ?, row_version = row_version + 1, updated_at = ? WHERE id = ?', $this->tables->draw()),
            [$version->number, $drawnAt, $version->drawId->value],
            [ParameterType::INTEGER, ParameterType::STRING, ParameterType::STRING],
        );
    }

    /**
     * {@inheritDoc}
     */
    public function findAssignment(DrawId $id, int $version, ParticipantRef $giver): ?StoredAssignment
    {
        $row = $this->connection->fetchAssociative(
            sprintf('SELECT draw_id, version, giver_ref, recipient_ref, revealed_at FROM %s WHERE draw_id = ? AND version = ? AND giver_ref = ?', $this->tables->assignment()),
            [$id->value, $version, $giver->value],
            [ParameterType::STRING, ParameterType::INTEGER, ParameterType::STRING],
        );

        // Byte-for-byte re-check before hydrating: a looser collation's look-alike (`bob ` for `Bob`) is never used.
        return $row !== false && ($row['giver_ref'] ?? null) === $giver->value ? $this->assignment($row) : null;
    }

    /**
     * {@inheritDoc}
     */
    public function markRevealed(DrawId $id, int $version, ParticipantRef $giver, DateTimeImmutable $at): bool
    {
        return $this->connection->executeStatement(
            sprintf('UPDATE %s SET revealed_at = ? WHERE draw_id = ? AND version = ? AND giver_ref = ? AND revealed_at IS NULL', $this->tables->assignment()),
            [self::format($at), $id->value, $version, $giver->value],
            [ParameterType::STRING, ParameterType::STRING, ParameterType::INTEGER, ParameterType::STRING],
        ) === 1;
    }

    /**
     * {@inheritDoc}
     */
    public function countRevealed(DrawId $id, int $version): int
    {
        return self::int($this->connection->fetchOne(
            sprintf('SELECT COUNT(*) FROM %s WHERE draw_id = ? AND version = ? AND revealed_at IS NOT NULL', $this->tables->assignment()),
            [$id->value, $version],
            [ParameterType::STRING, ParameterType::INTEGER],
        ));
    }

    /**
     * {@inheritDoc}
     */
    public function assignments(DrawId $id, ?int $version = null): array
    {
        $sql    = sprintf('SELECT draw_id, version, giver_ref, recipient_ref, revealed_at FROM %s WHERE draw_id = ?', $this->tables->assignment());
        $params = [$id->value];
        $types  = [ParameterType::STRING];
        if ($version !== null) {
            $sql .= ' AND version = ?';
            $params[] = $version;
            $types[]  = ParameterType::INTEGER;
        }
        $rows = [];
        foreach ($this->connection->fetchAllAssociative($sql . ' ORDER BY version, giver_ref', $params, $types) as $row) {
            $rows[] = $this->assignment($row);
        }

        return $rows;
    }

    /**
     * {@inheritDoc}
     */
    public function drawsWithGiver(ParticipantRef $giver): array
    {
        $ids = [];
        foreach ($this->connection->fetchFirstColumn(sprintf('SELECT DISTINCT draw_id FROM %s WHERE giver_ref = ? ORDER BY draw_id', $this->tables->assignment()), [$giver->value]) as $id) {
            $ids[] = new DrawId(self::string($id));
        }

        return $ids;
    }

    /**
     * {@inheritDoc}
     */
    public function rewriteAssignment(StoredAssignment $row, ParticipantRef $giver, string $storedRecipient): void
    {
        self::assertStoredRecipient($storedRecipient);
        $this->connection->executeStatement(
            sprintf('UPDATE %s SET giver_ref = ?, recipient_ref = ? WHERE draw_id = ? AND version = ? AND giver_ref = ?', $this->tables->assignment()),
            [$giver->value, $storedRecipient, $row->drawId->value, $row->version, $row->giver->value],
            [ParameterType::STRING, ParameterType::STRING, ParameterType::STRING, ParameterType::INTEGER, ParameterType::STRING],
        );
    }

    /**
     * {@inheritDoc}
     */
    public function replaceActor(DrawId $id, string $from, string $to): int
    {
        return (int) $this->connection->executeStatement(sprintf('UPDATE %s SET created_by = ? WHERE id = ? AND created_by = ?', $this->tables->draw()), [$to, $id->value, $from])
            + (int) $this->connection->executeStatement(sprintf('UPDATE %s SET drawn_by = ? WHERE draw_id = ? AND drawn_by = ?', $this->tables->version()), [$to, $id->value, $from]);
    }

    /**
     * {@inheritDoc}
     */
    public function drawsWithActor(string $actor): array
    {
        $ids = [];
        foreach ($this->connection->fetchFirstColumn(
            sprintf('SELECT id FROM %s WHERE created_by = ? UNION SELECT draw_id FROM %s WHERE drawn_by = ? ORDER BY 1', $this->tables->draw(), $this->tables->version()),
            [$actor, $actor],
        ) as $id) {
            $ids[] = new DrawId(self::string($id));
        }

        return $ids;
    }

    /**
     * {@inheritDoc}
     */
    public function versions(DrawId $id): array
    {
        $versions = [];
        foreach ($this->connection->fetchAllAssociative(sprintf('SELECT %s FROM %s WHERE draw_id = ? ORDER BY number', self::VERSION_COLUMNS, $this->tables->version()), [$id->value]) as $row) {
            $versions[] = $this->version($row);
        }

        return $versions;
    }

    /**
     * {@inheritDoc}
     */
    public function rewriteVersionDigests(DrawId $id, int $number, string $participantsDigest, ?string $exclusionsDigest): void
    {
        $this->connection->executeStatement(
            sprintf('UPDATE %s SET participants_digest = ?, exclusions_digest = ? WHERE draw_id = ? AND number = ?', $this->tables->version()),
            [$participantsDigest, $exclusionsDigest, $id->value, $number],
            [ParameterType::STRING, ParameterType::STRING, ParameterType::STRING, ParameterType::INTEGER],
        );
    }

    /**
     * {@inheritDoc}
     */
    public function currentAssignmentsOf(ParticipantRef $giver): array
    {
        $found = [];
        foreach ($this->connection->fetchFirstColumn(
            sprintf('SELECT d.id FROM %s d JOIN %s a ON a.draw_id = d.id AND a.version = d.current_version WHERE a.giver_ref = ? ORDER BY d.id', $this->tables->draw(), $this->tables->assignment()),
            [$giver->value],
        ) as $id) {
            $draw = $this->find(new DrawId(self::string($id)));
            $row  = $draw instanceof Draw ? $this->findAssignment($draw->id, $draw->currentVersion, $giver) : null;
            if ($draw instanceof Draw && $row instanceof StoredAssignment) {
                $found[] = [$draw, $row];
            }
        }

        return $found;
    }

    /**
     * {@inheritDoc}
     */
    public function deleteScope(DrawScope $scope): int
    {
        $deleted = 0;
        foreach ($this->findByScope($scope) as $draw) {
            $id = $draw->id->value;
            $this->connection->executeStatement(sprintf('DELETE FROM %s WHERE draw_id = ?', $this->tables->assignment()), [$id]);
            $this->connection->executeStatement(sprintf('DELETE FROM %s WHERE draw_id = ?', $this->tables->version()), [$id]);
            $deleted += (int) $this->connection->executeStatement(sprintf('DELETE FROM %s WHERE id = ?', $this->tables->draw()), [$id]);
        }

        return $deleted;
    }

    /**
     * {@inheritDoc}
     */
    public function purgeSuperseded(DateTimeImmutable $before, int $limit): int
    {
        $rows = $this->connection->fetchAllAssociative(
            sprintf("SELECT draw_id, number FROM %s WHERE status = 'superseded' AND superseded_at < ? ORDER BY superseded_at, draw_id, number LIMIT %d", $this->tables->version(), $limit),
            [self::format($before)],
        );
        foreach ($rows as $row) {
            $key   = [self::string($row['draw_id']), self::int($row['number'])];
            $types = [ParameterType::STRING, ParameterType::INTEGER];
            $this->connection->executeStatement(sprintf('DELETE FROM %s WHERE draw_id = ? AND version = ?', $this->tables->assignment()), $key, $types);
            $this->connection->executeStatement(sprintf('DELETE FROM %s WHERE draw_id = ? AND number = ?', $this->tables->version()), $key, $types);
        }

        return count($rows);
    }

    /**
     * A draw from its row.
     *
     * @param array<string, mixed> $row
     */
    private function draw(array $row): Draw
    {
        $currency = $row['budget_currency'];
        $date     = $row['exchange_date'];

        return new Draw(
            new DrawId(self::string($row['id'])),
            new DrawScope(self::string($row['scope_kind']), self::string($row['scope_id'])),
            DrawMode::from(self::string($row['mode'])),
            is_string($currency) ? new Money(self::int($row['budget_minor']), $currency) : null,
            is_string($date) ? new ExchangeDate(self::date($date)) : null,
            self::int($row['current_version']),
            self::int($row['row_version']),
            new ActorRef(self::string($row['created_by'])),
            self::parse(self::string($row['created_at'])),
            self::parse(self::string($row['updated_at'])),
        );
    }

    /**
     * A version from its row.
     *
     * @param array<string, mixed> $row
     */
    private function version(array $row): DrawVersion
    {
        $superseded = $row['superseded_at'];
        $key        = $row['idempotency_key'];

        return new DrawVersion(
            new DrawId(self::string($row['draw_id'])),
            self::int($row['number']),
            self::int($row['participant_count']),
            self::string($row['participants_digest']),
            is_string($row['exclusions_digest']) ? $row['exclusions_digest'] : null,
            DrawMode::from(self::string($row['mode'])),
            DrawAlgorithm::from(self::string($row['algorithm'])),
            self::int($row['attempts']),
            (bool) $row['inferable'],
            DrawVersionStatus::from(self::string($row['status'])),
            new ActorRef(self::string($row['drawn_by'])),
            self::parse(self::string($row['drawn_at'])),
            is_string($superseded) ? self::parse($superseded) : null,
            is_string($key) ? $key : null,
        );
    }

    /**
     * An assignment from its row.
     *
     * @param array<string, mixed> $row
     */
    private function assignment(array $row): StoredAssignment
    {
        $revealed = $row['revealed_at'];

        return new StoredAssignment(
            new DrawId(self::string($row['draw_id'])),
            self::int($row['version']),
            new ParticipantRef(self::string($row['giver_ref'])),
            self::string($row['recipient_ref']),
            is_string($revealed) ? self::parse($revealed) : null,
        );
    }

    /**
     * Refuses a stored recipient longer than its column (a cipher producing too long values).
     */
    private static function assertStoredRecipient(string $recipient): void
    {
        if (strlen($recipient) > self::MAX_STORED_RECIPIENT) {
            throw new LengthException('The stored recipient exceeds 255 bytes: check the assignment cipher.');
        }
    }

    /**
     * A string column.
     */
    private static function string(mixed $value): string
    {
        return is_string($value) ? $value : (is_numeric($value) ? (string) $value : '');
    }

    /**
     * An integer column.
     */
    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    /**
     * The `Y-m-d` part of a date column.
     */
    private static function date(string $value): string
    {
        return substr($value, 0, 10);
    }

    /**
     * A UTC instant at second precision.
     */
    private static function format(DateTimeImmutable $at): string
    {
        return $at->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    /**
     * A stored UTC instant.
     */
    private static function parse(string $value): DateTimeImmutable
    {
        return new DateTimeImmutable(substr($value, 0, 19), new DateTimeZone('UTC'));
    }
}
