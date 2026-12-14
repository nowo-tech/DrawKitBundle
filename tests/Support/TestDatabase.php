<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Tests\Support;

use Doctrine\Common\EventManager;
use Doctrine\DBAL\Configuration as DbalConfiguration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\Configuration;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Events;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Doctrine\ORM\Mapping\Driver\SimplifiedXmlDriver;
use Doctrine\ORM\Tools\SchemaTool;
use Nowo\DrawKitBundle\Infrastructure\Dbal\AfterCommit\AfterCommitMiddleware;
use Nowo\DrawKitBundle\Infrastructure\Dbal\AfterCommit\AfterCommitQueue;
use Nowo\DrawKitBundle\Infrastructure\Dbal\ConnectionOnlyRegistry;
use Nowo\DrawKitBundle\Infrastructure\Dbal\DbalWriteRunner;
use Nowo\DrawKitBundle\Infrastructure\Doctrine\SchemaMetadataListener;
use Nowo\TransactionDoctrine\DoctrineTransactionRunner;
use Nowo\TransactionDoctrine\WriteUnit\WriteUnit;
use Nowo\TransactionDoctrine\WriteUnit\WriteUnitPolicy;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;

use function array_values;
use function dirname;
use function getenv;
use function is_dir;
use function is_string;
use function method_exists;
use function mkdir;
use function sys_get_temp_dir;

use const PHP_VERSION_ID;

/**
 * The test database: `NOWO_TEST_DATABASE_URL` (CI matrix: MySQL 8.4 / 9.x, MariaDB 11.4, PostgreSQL 17) or a SQLite
 * file. Builds connections and an entity manager with the bundle's mapping (XML or attributes) and the schema listener.
 */
final class TestDatabase
{
    /** Entity namespace. */
    public const ENTITIES = 'Nowo\DrawKitBundle\Infrastructure\Doctrine\Entity';

    /**
     * The database URL.
     */
    public static function url(): string
    {
        $url = getenv('NOWO_TEST_DATABASE_URL');
        if (is_string($url) && $url !== '') {
            return $url;
        }
        $dir = sys_get_temp_dir() . '/nowo-draw-kit-tests';
        if (!is_dir($dir)) {
            mkdir($dir, 0o777, true);
        }

        return 'sqlite:///' . $dir . '/test.sqlite';
    }

    /**
     * Whether the database is a real server (not SQLite).
     */
    public static function isServer(): bool
    {
        $url = getenv('NOWO_TEST_DATABASE_URL');

        return is_string($url) && $url !== '';
    }

    /**
     * A new connection; with `$afterCommit`, through the bundle's after-commit middleware (as DoctrineBundle wires it).
     * DBAL 3 and 4 (DsnParser, middlewares).
     */
    public static function connection(?AfterCommitQueue $afterCommit = null): Connection
    {
        $config = new DbalConfiguration();
        if ($afterCommit instanceof AfterCommitQueue) {
            $config->setMiddlewares([new AfterCommitMiddleware($afterCommit)]);
        }

        $connection = DriverManager::getConnection((new DsnParser(['mysql' => 'pdo_mysql', 'pgsql' => 'pdo_pgsql', 'sqlite' => 'pdo_sqlite']))->parse(self::url()), $config);
        // DBAL 3 nests transactions without savepoints unless asked (DoctrineBundle `use_savepoints: true`, the
        // documented host setting); DBAL 4 always uses them.
        // @phpstan-ignore function.alreadyNarrowedType (true on DBAL 4 only; the helper also runs on DBAL 3)
        if (method_exists($connection, 'getNestTransactionsWithSavepoints') && !$connection->getNestTransactionsWithSavepoints()) {
            $connection->setNestTransactionsWithSavepoints(true);
        }

        return $connection;
    }

    /**
     * The table names of the connection's database (DBAL 3 and 4).
     *
     * @return list<string>
     */
    public static function tableNames(Connection $connection): array
    {
        $manager = $connection->createSchemaManager();
        // @phpstan-ignore function.alreadyNarrowedType (true on DBAL 4 only; the helper also runs on DBAL 3)
        if (!method_exists($manager, 'introspectTableNames')) {
            return array_values($manager->listTableNames());
        }
        $found = [];
        foreach ($manager->introspectTableNames() as $name) {
            $found[] = $name->getUnqualifiedName()->getValue();
        }

        return $found;
    }

    /**
     * The production write runner on a connection: transaction-doctrine write unit (replays on deadlock and lock-wait
     * timeout) around a savepoint-aware DBAL transaction, with the after-commit queue.
     */
    public static function writer(Connection $connection, ?AfterCommitQueue $afterCommit = null, ?ClockInterface $clock = null, ?LoggerInterface $logger = null): DbalWriteRunner
    {
        return new DbalWriteRunner(
            new WriteUnit(new ConnectionOnlyRegistry($connection), new WriteUnitPolicy(3), null, $clock, $logger),
            DoctrineTransactionRunner::forConnection($connection, 1, $logger),
            $connection,
            $afterCommit,
        );
    }

    /**
     * An entity manager on the connection with the bundle's mapping.
     */
    public static function entityManager(Connection $connection, string $mapping = 'xml', string $prefix = 'nowo_'): EntityManager
    {
        $config = new Configuration();
        $config->setMetadataDriverImpl($mapping === 'xml'
            ? new SimplifiedXmlDriver([dirname(__DIR__, 2) . '/src/Resources/config/doctrine' => self::ENTITIES])
            : new AttributeDriver([dirname(__DIR__, 2) . '/src/Infrastructure/Doctrine/Entity']));
        $config->setProxyDir(sys_get_temp_dir() . '/nowo-draw-kit-proxies');
        $config->setProxyNamespace('NowoDrawKitProxies');
        $config->setAutoGenerateProxyClasses(true);
        if (PHP_VERSION_ID >= 80400) {
            $config->enableNativeLazyObjects(true);
        }
        $events = new EventManager();
        $events->addEventListener([Events::loadClassMetadata], new SchemaMetadataListener($prefix));

        return new EntityManager($connection, $config, $events);
    }

    /**
     * Drops and creates the bundle's tables of the entity manager.
     */
    public static function reset(EntityManager $entityManager): void
    {
        $tool    = new SchemaTool($entityManager);
        $classes = $entityManager->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($classes);
        $tool->createSchema($classes);
    }

    /**
     * A fresh database: connection and empty bundle tables.
     */
    public static function fresh(string $mapping = 'xml', string $prefix = 'nowo_', ?AfterCommitQueue $afterCommit = null): Connection
    {
        $connection = self::connection($afterCommit);
        self::reset(self::entityManager($connection, $mapping, $prefix));

        return $connection;
    }

    /**
     * The platform family: `mysql`, `mariadb`, `postgresql` or `sqlite`.
     */
    public static function family(Connection $connection): string
    {
        $platform = $connection->getDatabasePlatform();

        return match (true) {
            $platform instanceof MariaDBPlatform       => 'mariadb',
            $platform instanceof AbstractMySQLPlatform => 'mysql',
            $platform instanceof PostgreSQLPlatform    => 'postgresql',
            default                                    => 'sqlite',
        };
    }

    /**
     * Makes a connection give up a lock wait after about one second.
     */
    public static function shortLockWait(Connection $connection): void
    {
        $connection->executeStatement(self::family($connection) === 'postgresql' ? "SET lock_timeout = '1000ms'" : 'SET SESSION innodb_lock_wait_timeout = 1');
    }
}
