<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Tests\Integration\DependencyInjection;

use Nowo\DrawKitBundle\Infrastructure\Symfony\DependencyInjection\ConfigurationTree;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;

final class ConfigurationTreeTest extends TestCase
{
    /**
     * @param array<string, mixed> $config
     *
     * @return array<string, mixed>
     */
    private static function process(array $config): array
    {
        $tree = new TreeBuilder('nowo_draw_kit');
        $root = $tree->getRootNode();
        self::assertInstanceOf(ArrayNodeDefinition::class, $root);
        ConfigurationTree::define($root);

        /** @var array<string, mixed> $result */
        $result = (new Processor())->process($tree->buildTree(), [$config]);

        return $result;
    }

    /**
     * A section of the processed configuration.
     *
     * @param array<string, mixed> $config
     *
     * @return array<string, mixed>
     */
    private static function section(array $config, string $key): array
    {
        $section = $config[$key] ?? null;
        self::assertIsArray($section);

        /** @var array<string, mixed> $result */
        $result = $section;

        return $result;
    }

    #[Test]
    public function theDefaultsFollowTheOwnerDecisions(): void
    {
        $config = self::process([]);
        self::assertTrue($config['one_per_scope']);
        self::assertSame('derangement', $config['default_mode']);
        self::assertNull($config['cipher']);
        self::assertNull($config['random_source']);
        self::assertSame(['entity_manager' => null, 'table_prefix' => 'nowo_', 'mapping' => 'xml'], $config['doctrine']);
        self::assertSame(['min_participants' => 2, 'max_participants' => 500, 'max_exclusions_per_participant' => 4, 'max_attempts' => 10000, 'exact_max_participants' => 16, 'exact_cycle_max_participants' => 14], $config['limits']);
        self::assertSame(['superseded_days' => 30], $config['retention']);
        self::assertSame(['access_checker' => null, 'allow_unauthenticated' => false, 'organizer_can_view_all' => false], $config['security']);
        self::assertSame(['auditkit' => true, 'sink' => null, 'log_level' => 'notice', 'log_reveals' => true], $config['audit']);
    }

    #[Test]
    public function allowAllNeedsAllowUnauthenticated(): void
    {
        self::assertSame('allow_all', self::section(self::process(['security' => ['access_checker' => 'allow_all', 'allow_unauthenticated' => true]]), 'security')['access_checker']);
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('allow_all needs allow_unauthenticated');
        self::process(['security' => ['access_checker' => 'allow_all']]);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalid(): iterable
    {
        yield 'unknown key' => [['colour' => 'red']];
        yield 'mode' => [['default_mode' => 'random']];
        yield 'prefix' => [['doctrine' => ['table_prefix' => 'Nowo-']]];
        yield 'prefix length' => [['doctrine' => ['table_prefix' => 'abcdefghijklmnopq']]];
        yield 'mapping' => [['doctrine' => ['mapping' => 'yaml']]];
        yield 'one participant' => [['limits' => ['min_participants' => 1]]];
        yield 'min over max' => [['limits' => ['min_participants' => 10, 'max_participants' => 5]]];
        yield 'exact cap' => [['limits' => ['exact_max_participants' => 19]]];
        yield 'retention' => [['retention' => ['superseded_days' => -1]]];
        yield 'log level' => [['audit' => ['log_level' => 'loud']]];
        yield 'replays' => [['transaction' => ['max_replays' => 0]]];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[Test]
    #[DataProvider('invalid')]
    public function invalidValuesFailTheBuild(array $config): void
    {
        $this->expectException(InvalidConfigurationException::class);
        self::process($config);
    }
}
