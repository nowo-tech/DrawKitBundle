<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Tests\Integration\Kernel;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Nowo\AuditKitBundle\ActionLog\ActionLogRecorderInterface;
use Nowo\DrawKitBundle\Infrastructure\Symfony\Event\DrawKitEvents;
use Nowo\DrawKitBundle\NowoDrawKitBundle;
use Nowo\DrawKitBundle\Testing\SeededRandomSource;
use Nowo\DrawKitBundle\Tests\Fixtures\AccessListener;
use Nowo\DrawKitBundle\Tests\Fixtures\MapDirectory;
use Nowo\DrawKitBundle\Tests\Fixtures\PrefixCipher;
use Nowo\DrawKitBundle\Tests\Fixtures\RecordingAuditSink;
use Nowo\DrawKitBundle\Tests\Fixtures\RecordingLogger;
use Nowo\DrawKitBundle\Tests\Fixtures\RoleChecker;
use Nowo\DrawKitBundle\Tests\Support\TestDatabase;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;

use function array_replace_recursive;
use function dirname;
use function md5;
use function serialize;
use function sys_get_temp_dir;

/**
 * Kernel of the integration tests: FrameworkBundle, DoctrineBundle and the bundle; SecurityBundle on request; the
 * AuditKit recorder as a synthetic service on request. Clock: MockClock 2026-12-01 10:00 UTC; logger: a
 * {@see RecordingLogger}.
 *
 * Host kinds (REQ-ARCH-001): `standard` = default entity manager, attribute mapping, default directory, resolver and
 * deny-all checker; `ddd` = a second connection and entity manager `draw`, XML mapping, prefix `acme_`, a host
 * directory, a host role checker and a cipher; `named` = the default entity manager is `main`; `first` = no default
 * entity manager declared, the first one (`primary`) is used.
 */
final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    /**
     * @param array<string, mixed> $bundleConfig `nowo_draw_kit` configuration (merged over the host defaults)
     * @param array<string, bool> $features security, auditkit, seeded (random source = SeededRandomSource), no_debug (production-like: no traceable dispatcher, no DBAL query collection)
     * @param 'ddd'|'first'|'named'|'standard' $host
     */
    public function __construct(
        private readonly array $bundleConfig = [],
        private readonly array $features = [],
        private readonly string $host = 'standard',
        string $environment = 'test',
    ) {
        parent::__construct($environment, !($features['no_debug'] ?? false));
    }

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new DoctrineBundle();
        if ($this->feature('security')) {
            yield new SecurityBundle();
        }
        yield new NowoDrawKitBundle();
    }

    public function getProjectDir(): string
    {
        return dirname(__DIR__, 3);
    }

    public function getCacheDir(): string
    {
        return sys_get_temp_dir() . '/nowo-draw-kit-kernel/' . $this->id() . '/cache';
    }

    public function getLogDir(): string
    {
        return sys_get_temp_dir() . '/nowo-draw-kit-kernel/' . $this->id() . '/log';
    }

    protected function build(ContainerBuilder $container): void
    {
        $container->register('test.mock_clock', MockClock::class)->setArguments(['2026-12-01 10:00:00', 'UTC'])->setPublic(true);
        $container->register('logger', RecordingLogger::class)->setPublic(true);
        $container->register('test.audit', RecordingAuditSink::class)->setPublic(true);
        $container->register('test.seeded', SeededRandomSource::class)->setArguments([7]);
        $container->register('test.directory', MapDirectory::class)->setArguments([['alice' => 'p-alice', 'bob' => 'p-bob']]);
        $container->register('test.cipher', PrefixCipher::class);
        $container->register('test.checker', RoleChecker::class);
        $container->register('test.access_listener', AccessListener::class)->setPublic(true)
            ->addTag('kernel.event_listener', ['event' => DrawKitEvents::ACCESS_CHECK, 'method' => 'onAccessCheck']);
        if ($this->feature('auditkit')) {
            $container->register(ActionLogRecorderInterface::class)->setSynthetic(true)->setPublic(true);
        }
        $container->addCompilerPass(new TestOverridesPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, -1000);
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'test'                  => true,
            'secret'                => 'draw-kit-test',
            'http_method_override'  => false,
            'handle_all_throwables' => true,
            'php_errors'            => ['log' => true],
            'translator'            => ['fallbacks' => ['en']],
        ]);
        $url = TestDatabase::url();
        $container->extension('doctrine', match ($this->host) {
            'ddd' => [
                'dbal' => ['default_connection' => 'default', 'connections' => ['default' => ['url' => $url], 'draw' => ['url' => $url]]],
                'orm'  => ['default_entity_manager' => 'default', 'entity_managers' => [
                    'default' => ['connection' => 'default'],
                    'draw'    => ['connection' => 'draw'],
                ]],
            ],
            'named' => ['dbal' => ['url' => $url], 'orm' => ['default_entity_manager' => 'main', 'entity_managers' => ['main' => ['connection' => 'default']]]],
            'first' => ['dbal' => ['url' => $url], 'orm' => ['entity_managers' => ['primary' => ['connection' => 'default'], 'secondary' => ['connection' => 'default']]]],
            default => ['dbal' => ['url' => $url], 'orm' => ['entity_managers' => ['default' => ['connection' => 'default']]]],
        });
        if ($this->feature('security')) {
            $container->extension('security', [
                'providers' => ['memory' => ['memory' => ['users' => [
                    'org'   => ['password' => 'x', 'roles' => ['ROLE_ORGANIZER']],
                    'alice' => ['password' => 'x', 'roles' => ['ROLE_USER']],
                ]]]],
                'firewalls' => ['main' => ['lazy' => true, 'provider' => 'memory']],
            ]);
        }
        $defaults = ['audit' => ['auditkit' => false]];
        if ($this->feature('seeded')) {
            $defaults['random_source'] = 'test.seeded';
        }
        $defaults += $this->host === 'ddd'
            ? [
                'participant_directory' => 'test.directory',
                'cipher'                => 'test.cipher',
                'doctrine'              => ['entity_manager' => 'draw', 'mapping' => 'xml', 'table_prefix' => 'acme_'],
                'security'              => ['access_checker' => 'test.checker'],
            ]
            : ['doctrine' => ['mapping' => $this->host === 'standard' ? 'attribute' : 'xml']];
        $container->extension('nowo_draw_kit', array_replace_recursive($defaults, $this->bundleConfig));
    }

    private function feature(string $name): bool
    {
        return $this->features[$name] ?? false;
    }

    private function id(): string
    {
        return md5(serialize([$this->bundleConfig, $this->features, $this->host, $this->environment, TestDatabase::url()]));
    }
}
