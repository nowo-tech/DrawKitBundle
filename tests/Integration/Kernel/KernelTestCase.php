<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Tests\Integration\Kernel;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Nowo\DrawKitBundle\Application\DrawOperationsInterface;
use Nowo\DrawKitBundle\Tests\Fixtures\AccessListener;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Filesystem\Filesystem;

use function sys_get_temp_dir;

/**
 * Boots {@see TestKernel}, creates the bundle's tables and runs commands. The compiled containers of a previous run
 * are removed once per class, so the extension, the configuration tree and the compiler passes really run (coverage).
 */
abstract class KernelTestCase extends TestCase
{
    protected ?TestKernel $kernel = null;

    public static function setUpBeforeClass(): void
    {
        (new Filesystem())->remove(sys_get_temp_dir() . '/nowo-draw-kit-kernel');
    }

    protected function tearDown(): void
    {
        $this->kernel?->shutdown();
        $this->kernel = null;
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, bool> $features
     * @param 'ddd'|'first'|'named'|'standard' $host
     */
    protected function boot(array $config = [], array $features = [], string $host = 'standard', bool $schema = true, string $environment = 'test'): ContainerInterface
    {
        $this->kernel?->shutdown();
        $this->kernel = new TestKernel($config, $features, $host, $environment);
        $this->kernel->boot();
        if ($schema) {
            $manager = $this->container()->get('nowo_draw_kit.entity_manager');
            self::assertInstanceOf(EntityManagerInterface::class, $manager);
            $tool    = new SchemaTool($manager);
            $classes = $manager->getMetadataFactory()->getAllMetadata();
            $tool->dropSchema($classes);
            $tool->createSchema($classes);
        }

        return $this->container();
    }

    /**
     * The test container of the booted kernel.
     *
     * @phpstan-impure
     */
    protected function container(): ContainerInterface
    {
        self::assertNotNull($this->kernel);
        $container = $this->kernel->getContainer()->get('test.service_container');
        self::assertInstanceOf(ContainerInterface::class, $container);

        return $container;
    }

    /**
     * A service of the expected class.
     *
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    protected function service(string $id, string $class): object
    {
        $service = $this->container()->get($id);
        self::assertInstanceOf($class, $service);

        return $service;
    }

    protected function operations(): DrawOperationsInterface
    {
        return $this->service(DrawOperationsInterface::class, DrawOperationsInterface::class);
    }

    protected function connection(): Connection
    {
        return $this->service('nowo_draw_kit.connection', Connection::class);
    }

    protected function listener(): AccessListener
    {
        return $this->service('test.access_listener', AccessListener::class);
    }

    /**
     * Runs a command.
     *
     * @param array<string, mixed> $input
     */
    protected function command(string $name, array $input = []): CommandTester
    {
        self::assertNotNull($this->kernel);
        $application = new Application($this->kernel);
        $tester      = new CommandTester($application->find($name));
        $tester->execute($input, ['interactive' => false]);

        return $tester;
    }
}
