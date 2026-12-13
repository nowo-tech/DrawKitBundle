<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Tests\Unit\Infrastructure;

use Nowo\DrawKitBundle\Domain\Audit\DrawAuditRecord;
use Nowo\DrawKitBundle\Domain\Model\ActorRef;
use Nowo\DrawKitBundle\Domain\Model\DrawScope;
use Nowo\DrawKitBundle\Domain\Model\ParticipantRef;
use Nowo\DrawKitBundle\Infrastructure\Dbal\TableNames;
use Nowo\DrawKitBundle\Infrastructure\Random\CsprngRandomSource;
use Nowo\DrawKitBundle\Infrastructure\Support\AnyScopeResolver;
use Nowo\DrawKitBundle\Infrastructure\Support\IdentityParticipantDirectory;
use Nowo\DrawKitBundle\Infrastructure\Support\PsrLogAuditSink;
use Nowo\DrawKitBundle\Infrastructure\Support\UuidV7IdGenerator;
use Nowo\DrawKitBundle\Testing\SeededRandomSource;
use Nowo\DrawKitBundle\Tests\Fixtures\RecordingLogger;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;

final class SupportTest extends TestCase
{
    #[Test]
    public function randomSources(): void
    {
        $csprng = new CsprngRandomSource();
        self::assertTrue($csprng->isCryptographicallySecure());
        for ($i = 0; $i < 100; ++$i) {
            $value = $csprng->int(3, 5);
            self::assertGreaterThanOrEqual(3, $value);
            self::assertLessThanOrEqual(5, $value);
        }
        $seeded = new SeededRandomSource(9);
        self::assertFalse($seeded->isCryptographicallySecure());
        $again = new SeededRandomSource(9);
        self::assertSame($seeded->int(0, 1000), $again->int(0, 1000), 'reproducible');
    }

    #[Test]
    public function idsTablesDirectoryAndResolver(): void
    {
        $ids = new UuidV7IdGenerator();
        self::assertMatchesRegularExpression('/\A[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/', $ids->generate());
        $tables = new TableNames('acme_');
        self::assertSame(['acme_draw', 'acme_draw_version', 'acme_draw_assignment'], [$tables->draw(), $tables->version(), $tables->assignment()]);
        self::assertSame('nowo_draw', (new TableNames())->draw());

        $directory = new IdentityParticipantDirectory();
        $scope     = new DrawScope('plan', 'p1');
        self::assertSame('ana', $directory->participantFor($scope, new ActorRef('ana'))?->value);
        self::assertNull($directory->participantFor($scope, ActorRef::system()));
        self::assertTrue($directory->isMember($scope, new ParticipantRef('x')));
        self::assertTrue((new AnyScopeResolver())->exists($scope));
    }

    #[Test]
    public function thePsrAuditSinkLogsAtTheConfiguredLevel(): void
    {
        $logger = new RecordingLogger();
        (new PsrLogAuditSink($logger, LogLevel::INFO))->record(new DrawAuditRecord('purge', ActorRef::system(), null, null, ['versions' => 2]));
        self::assertSame(LogLevel::INFO, $logger->records[0]['level']);
        self::assertSame('Draw kit {action} by {actor}.', $logger->records[0]['message']);
        self::assertSame(2, $logger->records[0]['context']['versions']);
        (new PsrLogAuditSink(null))->record(new DrawAuditRecord('purge', ActorRef::system()));
        self::assertCount(1, $logger->records);
    }
}
