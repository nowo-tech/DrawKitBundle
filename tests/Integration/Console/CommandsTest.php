<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Tests\Integration\Console;

use Nowo\DrawKitBundle\Domain\Draw\DrawRequest;
use Nowo\DrawKitBundle\Domain\Model\ActorRef;
use Nowo\DrawKitBundle\Domain\Model\DrawScope;
use Nowo\DrawKitBundle\Domain\Model\Money;
use Nowo\DrawKitBundle\Domain\Model\ParticipantRef;
use Nowo\DrawKitBundle\Tests\Integration\Kernel\KernelTestCase;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Command\Command;

/**
 * The console commands (contract section 14): status as the system actor, erasure with confirmation, purge.
 */
final class CommandsTest extends KernelTestCase
{
    #[Test]
    public function statusIsGatedAndPrintsNoPair(): void
    {
        $this->boot([], [], 'ddd');
        $missing = $this->command('nowo:draw-kit:status', ['draw-id' => '0193b8a0-0000-7000-8000-00000000ffff']);
        self::assertSame(Command::FAILURE, $missing->getStatusCode());
        self::assertStringContainsString('[ACCESS_001]', $missing->getDisplay());

        $this->listener()->grant = ['org'];
        $operations              = $this->operations();
        $draw                    = $operations->configure(new DrawScope('team', 't1'), new ActorRef('org'), new Money(2500, 'EUR'));
        $operations->run(new DrawRequest($draw->id, [new ParticipantRef('p-alice'), new ParticipantRef('p-bob'), new ParticipantRef('p-carol'), new ParticipantRef('p-dan')], new ActorRef('org')));
        $status = $this->command('nowo:draw-kit:status', ['draw-id' => $draw->id->value]);
        self::assertSame(Command::SUCCESS, $status->getStatusCode());
        $display = $status->getDisplay();
        self::assertStringContainsString('team:t1', $display);
        self::assertStringContainsString('2500 EUR', $display);
        self::assertStringContainsString('2026-12-01 10:00:00', $display);
        self::assertStringNotContainsString('p-alice', $display);
    }

    #[Test]
    public function statusIsDeniedByDefault(): void
    {
        $this->boot();
        $this->listener()->grant = ['org'];
        $draw                    = $this->operations()->configure(new DrawScope('plan', 'p1'), new ActorRef('org'));
        $this->listener()->grant = [];
        $status                  = $this->command('nowo:draw-kit:status', ['draw-id' => $draw->id->value]);
        self::assertSame(Command::FAILURE, $status->getStatusCode());
        self::assertStringContainsString('[ACCESS_002] Access denied.', $status->getDisplay());
        self::assertStringContainsString('[DRAW_000]', $this->command('nowo:draw-kit:status', ['draw-id' => 'not-a-uuid'])->getDisplay());
    }

    #[Test]
    public function forgetNeedsConfirmationAndPurgeRuns(): void
    {
        $this->boot();
        $this->listener()->grant = ['org'];
        $operations              = $this->operations();
        $draw                    = $operations->configure(new DrawScope('plan', 'p1'), new ActorRef('org'));
        $operations->run(new DrawRequest($draw->id, [new ParticipantRef('ana'), new ParticipantRef('ben')], new ActorRef('org')));

        $refused = $this->command('nowo:draw-kit:forget-participant', ['participant' => 'ana']);
        self::assertSame(Command::INVALID, $refused->getStatusCode());
        self::assertEquals(1, $this->connection()->fetchOne("SELECT COUNT(*) FROM nowo_draw_assignment WHERE giver_ref = 'ana'"));

        $forget = $this->command('nowo:draw-kit:forget-participant', ['participant' => 'ana', '--yes' => true]);
        self::assertSame(Command::SUCCESS, $forget->getStatusCode());
        self::assertStringContainsString('1 draw(s) changed as participant, 0 as organizer.', $forget->getDisplay());
        self::assertEquals(0, $this->connection()->fetchOne("SELECT COUNT(*) FROM nowo_draw_assignment WHERE giver_ref = 'ana' OR recipient_ref = 'ana'"));
        $invalid = $this->command('nowo:draw-kit:forget-participant', ['participant' => ' ana', '--yes' => true]);
        self::assertSame(Command::FAILURE, $invalid->getStatusCode());
        self::assertStringContainsString('[DRAW_000]', $invalid->getDisplay());
        $organizer = $this->command('nowo:draw-kit:forget-participant', ['participant' => 'nobody', '--actor' => 'org', '--yes' => true]);
        self::assertStringContainsString('0 draw(s) changed as participant, 1 as organizer.', $organizer->getDisplay());
        self::assertEquals(0, $this->connection()->fetchOne("SELECT COUNT(*) FROM nowo_draw WHERE created_by = 'org'"));

        $purge = $this->command('nowo:draw-kit:purge');
        self::assertSame(Command::SUCCESS, $purge->getStatusCode());
        self::assertStringContainsString('0 superseded version(s) deleted.', $purge->getDisplay());
    }
}
