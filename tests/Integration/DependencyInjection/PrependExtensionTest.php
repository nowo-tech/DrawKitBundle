<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Tests\Integration\DependencyInjection;

use Doctrine\Bundle\DoctrineBundle\DependencyInjection\DoctrineExtension;
use Nowo\DrawKitBundle\NowoDrawKitBundle;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;

use function array_values;
use function sys_get_temp_dir;

/**
 * The prepended Doctrine mapping: XML by default or attributes, on the configured entity manager or the host's
 * default one; nothing without DoctrineBundle.
 */
final class PrependExtensionTest extends TestCase
{
    /**
     * @param list<array<string, mixed>> $drawKit
     * @param list<array<string, mixed>> $doctrine
     *
     * @return list<array<string, mixed>>
     */
    private function prepend(array $drawKit, array $doctrine, bool $withDoctrine = true): array
    {
        $builder = new ContainerBuilder();
        $builder->setParameter('kernel.environment', 'test');
        $builder->setParameter('kernel.build_dir', sys_get_temp_dir());
        $own = (new NowoDrawKitBundle())->getContainerExtension();
        self::assertInstanceOf(PrependExtensionInterface::class, $own);
        $builder->registerExtension($own);
        if ($withDoctrine) {
            $builder->registerExtension(new DoctrineExtension());
            foreach ($doctrine as $config) {
                $builder->loadFromExtension('doctrine', $config);
            }
        }
        foreach ($drawKit as $config) {
            $builder->loadFromExtension('nowo_draw_kit', $config);
        }
        $own->prepend($builder);

        /** @var list<array<string, mixed>> $result */
        $result = $withDoctrine ? array_values($builder->getExtensionConfig('doctrine')) : [];

        return $result;
    }

    /**
     * The entity managers of the first (prepended) Doctrine configuration.
     *
     * @param list<array<string, mixed>> $configs
     *
     * @return array<string, mixed>
     */
    private static function managers(array $configs): array
    {
        $orm = $configs[0]['orm'] ?? null;
        self::assertIsArray($orm);
        /** @var array<string, mixed> $managers */
        $managers = $orm['entity_managers'] ?? null;
        self::assertIsArray($managers);

        return $managers;
    }

    /**
     * The mapping type prepended on an entity manager.
     *
     * @param array<string, mixed> $managers
     */
    private static function type(array $managers, string $manager): mixed
    {
        $config = $managers[$manager] ?? null;
        self::assertIsArray($config);
        $mappings = $config['mappings'] ?? null;
        self::assertIsArray($mappings);
        $mapping = $mappings[NowoDrawKitBundle::MAPPING_NAME] ?? null;
        self::assertIsArray($mapping);

        return $mapping['type'] ?? null;
    }

    #[Test]
    public function theMappingGoesToTheRightEntityManager(): void
    {
        $default = $this->prepend([], []);
        self::assertSame('xml', self::type(self::managers($default), 'default'));

        $named = $this->prepend([['doctrine' => ['entity_manager' => 'draw', 'mapping' => 'attribute']]], []);
        self::assertSame('attribute', self::type(self::managers($named), 'draw'));

        $hostDefault = $this->prepend([['doctrine' => ['entity_manager' => '']]], [['orm' => ['default_entity_manager' => 'main']]]);
        self::assertArrayHasKey('main', self::managers($hostDefault));

        $first = $this->prepend([], [['orm' => ['entity_managers' => ['primary' => [], 'secondary' => []]]]]);
        self::assertArrayHasKey('primary', self::managers($first));
    }

    #[Test]
    public function withoutDoctrineNothingIsPrepended(): void
    {
        self::assertSame([], $this->prepend([], [], false));
    }
}
