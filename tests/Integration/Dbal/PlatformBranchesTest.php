<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Tests\Integration\Dbal;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Platforms\MySQL84Platform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Doctrine\Persistence\Mapping\RuntimeReflectionService;
use InvalidArgumentException;
use Nowo\DrawKitBundle\Infrastructure\Dbal\ConnectionOnlyRegistry;
use Nowo\DrawKitBundle\Infrastructure\Dbal\DbalSql;
use Nowo\DrawKitBundle\Infrastructure\Doctrine\Entity\DrawAssignmentRow;
use Nowo\DrawKitBundle\Infrastructure\Doctrine\Entity\DrawRow;
use Nowo\DrawKitBundle\Infrastructure\Doctrine\SchemaMetadataListener;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use stdClass;

use function array_keys;
use function dirname;

/**
 * Platform branches checked without a server (the real MySQL / MariaDB / PostgreSQL behaviour is in the Database
 * suite): insert-or-ignore SQL, the collation listener, the connection-only registry.
 */
final class PlatformBranchesTest extends TestCase
{
    /**
     * @param list<array{string, list<mixed>, list<mixed>}> $statements
     */
    private function connection(AbstractPlatform $platform, array &$statements = []): Connection
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('getDatabasePlatform')->willReturn($platform);
        $connection->method('executeStatement')->willReturnCallback(static function (string $sql, array $params = [], array $types = []) use (&$statements): int {
            $statements[] = [$sql, $params, $types];

            return 1;
        });

        return $connection;
    }

    #[Test]
    public function insertIgnoreUsesThePlatformSyntax(): void
    {
        $statements = [];
        self::assertSame(1, DbalSql::insertIgnore($this->connection(new MySQL84Platform(), $statements), 'nowo_draw', ['scope_kind' => 'plan', 'current_version' => 0, 'budget_minor' => null], ['scope_kind', 'scope_id']));
        self::assertSame(1, DbalSql::insertIgnore($this->connection(new PostgreSQLPlatform(), $statements), 'nowo_draw', ['scope_kind' => 'plan'], ['scope_kind', 'scope_id']));
        self::assertSame([
            ['INSERT INTO nowo_draw (scope_kind, current_version, budget_minor) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE scope_kind = scope_kind', ['plan', 0, null], [ParameterType::STRING, ParameterType::INTEGER, ParameterType::STRING]],
            ['INSERT INTO nowo_draw (scope_kind) VALUES (?) ON CONFLICT (scope_kind, scope_id) DO NOTHING', ['plan'], [ParameterType::STRING]],
        ], $statements);
    }

    /**
     * @param class-string $class
     *
     * @return ClassMetadata<object>
     */
    private function metadata(string $class): ClassMetadata
    {
        $metadata = new ClassMetadata($class);
        $metadata->initializeReflection(new RuntimeReflectionService());
        (new AttributeDriver([dirname(__DIR__, 3) . '/src/Infrastructure/Doctrine/Entity']))->loadMetadataForClass($class, $metadata);

        return $metadata;
    }

    /**
     * @param ClassMetadata<object> $metadata
     */
    private function load(ClassMetadata $metadata, AbstractPlatform $platform, string $prefix = 'nowo_'): void
    {
        $manager = $this->createMock(EntityManagerInterface::class);
        $manager->method('getConnection')->willReturn($this->connection($platform));
        (new SchemaMetadataListener($prefix))->loadClassMetadata(new LoadClassMetadataEventArgs($metadata, $manager));
    }

    #[Test]
    public function mysqlAndMariadbGetBinaryCollationsOnExactKeys(): void
    {
        $draw = $this->metadata(DrawRow::class);
        $this->load($draw, new MariaDBPlatform(), 'acme_');
        self::assertSame('acme_draw', $draw->getTableName());
        self::assertSame(['acme_draw_scope_uniq'], array_keys($draw->table['uniqueConstraints'] ?? []));
        self::assertSame(['charset' => 'utf8mb4', 'collation' => 'utf8mb4_nopad_bin'], $draw->fieldMappings['scopeId']->options);
        self::assertNull($draw->fieldMappings['currentVersion']->options, 'not an identifier');

        $assignment = $this->metadata(DrawAssignmentRow::class);
        $this->load($assignment, new MySQL84Platform());
        self::assertSame(['nowo_draw_assignment_giver_idx'], array_keys($assignment->table['indexes'] ?? []));
        self::assertSame(['charset' => 'utf8mb4', 'collation' => 'utf8mb4_0900_bin'], $assignment->fieldMappings['recipientRef']->options);
    }

    #[Test]
    public function postgresqlKeepsItsCollationAndOtherEntitiesAreLeftAlone(): void
    {
        $draw = $this->metadata(DrawRow::class);
        $this->load($draw, new PostgreSQLPlatform(), '');
        self::assertSame('draw', $draw->getTableName());
        self::assertNull($draw->fieldMappings['scopeId']->options);

        $foreign = new ClassMetadata(stdClass::class);
        $foreign->setPrimaryTable(['name' => 'host_table']);
        $this->load($foreign, new MySQL84Platform());
        self::assertSame('host_table', $foreign->getTableName());
    }

    #[Test]
    public function theRegistryKnowsOnlyTheConnection(): void
    {
        $connection = $this->connection(new MySQL84Platform());
        $registry   = new ConnectionOnlyRegistry($connection);
        self::assertSame($connection, $registry->getConnection());
        self::assertSame($connection, $registry->getConnection('anything'));
        self::assertSame('nowo_draw_kit', $registry->getDefaultConnectionName());
        self::assertSame(['nowo_draw_kit' => $connection], $registry->getConnections());
        self::assertSame(['nowo_draw_kit' => 'nowo_draw_kit'], $registry->getConnectionNames());
        self::assertSame('nowo_draw_kit', $registry->getDefaultManagerName());
        self::assertSame([], $registry->getManagers());
        self::assertSame([], $registry->getManagerNames());
        self::assertNull($registry->getManagerForClass(DrawRow::class));
        foreach ([
            static fn (): object => $registry->getManager(),
            static fn (): object => $registry->resetManager(),
            static fn (): object => $registry->getRepository(DrawRow::class),
        ] as $call) {
            try {
                $call();
                self::fail('a manager was returned');
            } catch (InvalidArgumentException $e) {
                self::assertSame('The draw kit write unit has no entity manager.', $e->getMessage());
            }
        }
    }
}
