<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Tests\Integration\DependencyInjection;

use InvalidArgumentException;
use Nowo\AuditKitBundle\ActionLog\ActionLogRecorderInterface;
use Nowo\DrawKitBundle\Bridge\AuditKit\AuditKitDrawAuditSink;
use Nowo\DrawKitBundle\Domain\Draw\DrawRequest;
use Nowo\DrawKitBundle\Domain\Exception\AccessDeniedException;
use Nowo\DrawKitBundle\Domain\Model\ActorRef;
use Nowo\DrawKitBundle\Domain\Model\DrawScope;
use Nowo\DrawKitBundle\Domain\Model\ParticipantRef;
use Nowo\DrawKitBundle\Domain\Port\DrawAuditSinkInterface;
use Nowo\DrawKitBundle\Domain\Port\RandomSourceInterface;
use Nowo\DrawKitBundle\Infrastructure\Random\CsprngRandomSource;
use Nowo\DrawKitBundle\Infrastructure\Support\PsrLogAuditSink;
use Nowo\DrawKitBundle\Testing\SeededRandomSource;
use Nowo\DrawKitBundle\Tests\Fixtures\RecordingAuditSink;
use Nowo\DrawKitBundle\Tests\Fixtures\RecordingLogger;
use Nowo\DrawKitBundle\Tests\Integration\Kernel\KernelTestCase;
use PHPUnit\Framework\Attributes\Test;

use function in_array;

/**
 * The bundle in a standard host and in a DDD host (REQ-ARCH-001): wiring, deny by default, the real write unit,
 * the random source guard, the audit sinks.
 */
final class BundleWiringTest extends KernelTestCase
{
    #[Test]
    public function aStandardHostIsDeniedByDefaultAndWorksOnceAListenerGrants(): void
    {
        $this->boot();
        self::assertInstanceOf(CsprngRandomSource::class, $this->container()->get(RandomSourceInterface::class));
        self::assertTrue($this->service(RandomSourceInterface::class, CsprngRandomSource::class)->isCryptographicallySecure());
        $operations = $this->operations();
        try {
            $operations->configure(new DrawScope('plan', 'p1'), new ActorRef('org'));
            self::fail('Deny by default was not applied.');
        } catch (AccessDeniedException) {
            self::addToAssertionCount(1);
        }

        $this->listener()->grant = ['org', 'ana'];
        $draw                    = $operations->configure(new DrawScope('plan', 'p1'), new ActorRef('org'));
        $result                  = $operations->run(new DrawRequest($draw->id, [new ParticipantRef('ana'), new ParticipantRef('ben'), new ParticipantRef('carla'), new ParticipantRef('dani')], new ActorRef('org')));
        self::assertSame(1, $result->version);
        self::assertContains($operations->revealOwn($draw->id, new ActorRef('ana'))->recipient->value, ['ben', 'carla', 'dani']);
        self::assertEquals(4, $this->connection()->fetchOne('SELECT COUNT(*) FROM nowo_draw_assignment'));

        $logger  = $this->service('logger', RecordingLogger::class);
        $actions = [];
        foreach ($logger->records as $record) {
            if ($record['message'] === 'Draw kit {action} by {actor}.') {
                $actions[] = $record['context']['action'];
            }
        }
        self::assertSame(['configure', 'run'], $actions);
    }

    #[Test]
    public function aDddHostUsesItsOwnEntityManagerPrefixDirectoryCheckerAndCipher(): void
    {
        $this->boot([], [], 'ddd');
        self::assertSame($this->container()->get('doctrine.dbal.draw_connection'), $this->connection());
        $this->listener()->grant = ['org', 'alice'];
        $operations              = $this->operations();
        $draw                    = $operations->configure(new DrawScope('team', 't1'), new ActorRef('org'));
        $operations->run(new DrawRequest($draw->id, [new ParticipantRef('p-alice'), new ParticipantRef('p-bob'), new ParticipantRef('p-carol')], new ActorRef('org')));
        $stored = $this->connection()->fetchFirstColumn('SELECT recipient_ref FROM acme_draw_assignment');
        self::assertCount(3, $stored);
        foreach ($stored as $value) {
            self::assertFalse(in_array($value, ['p-alice', 'p-bob', 'p-carol'], true), 'sealed by the cipher');
        }
        self::assertContains($operations->revealOwn($draw->id, new ActorRef('alice'))->recipient->value, ['p-bob', 'p-carol']);
    }

    #[Test]
    public function theEntityManagerFollowsTheHostDefault(): void
    {
        $this->boot([], [], 'named');
        self::assertSame($this->container()->get('doctrine.orm.main_entity_manager'), $this->container()->get('nowo_draw_kit.entity_manager'));
        $this->boot([], [], 'first');
        self::assertSame($this->container()->get('doctrine.orm.primary_entity_manager'), $this->container()->get('nowo_draw_kit.entity_manager'));
    }

    #[Test]
    public function aSeededSourceIsForTestsOnly(): void
    {
        $this->boot([], ['seeded' => true], schema: false);
        self::assertInstanceOf(SeededRandomSource::class, $this->container()->get(RandomSourceInterface::class));
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('random_source is for tests only');
        $this->boot([], ['seeded' => true], schema: false, environment: 'prod');
    }

    #[Test]
    public function auditSinks(): void
    {
        $this->boot(['audit' => ['sink' => 'test.audit']]);
        self::assertInstanceOf(RecordingAuditSink::class, $this->container()->get(DrawAuditSinkInterface::class));

        $this->boot(['audit' => ['auditkit' => true]], schema: false);
        self::assertInstanceOf(PsrLogAuditSink::class, $this->container()->get(DrawAuditSinkInterface::class), 'no recorder: PSR-3');
        self::assertFalse($this->container()->has(AuditKitDrawAuditSink::class));

        $this->boot(['audit' => ['auditkit' => true]], ['auditkit' => true]);
        $recorder = $this->createMock(ActionLogRecorderInterface::class);
        $recorder->expects(self::once())->method('recordAndFlush')->with('draw_kit.configure', null, null, self::isArray(), 'plan:p1');
        $this->container()->set(ActionLogRecorderInterface::class, $recorder);
        self::assertInstanceOf(AuditKitDrawAuditSink::class, $this->container()->get(DrawAuditSinkInterface::class));
        $this->listener()->grant = ['org'];
        $this->operations()->configure(new DrawScope('plan', 'p1'), new ActorRef('org'));
    }

    #[Test]
    public function theOperationsArePublicAndStateless(): void
    {
        $container = $this->boot(schema: false);
        self::assertTrue($this->kernel?->getContainer()->has('Nowo\DrawKitBundle\Application\DrawOperationsInterface'));
        self::assertSame($container->get('Nowo\DrawKitBundle\Application\DrawOperations'), $this->operations());
    }
}
