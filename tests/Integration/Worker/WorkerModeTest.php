<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Tests\Integration\Worker;

use Nowo\DrawKitBundle\Domain\Draw\DrawRequest;
use Nowo\DrawKitBundle\Domain\Exception\AccessDeniedException;
use Nowo\DrawKitBundle\Domain\Model\ActorRef;
use Nowo\DrawKitBundle\Domain\Model\DrawScope;
use Nowo\DrawKitBundle\Domain\Model\ParticipantRef;
use Nowo\DrawKitBundle\Tests\Fixtures\RecordingLogger;
use Nowo\DrawKitBundle\Tests\Integration\Kernel\KernelTestCase;
use PHPUnit\Framework\Attributes\Test;

use function gc_collect_cycles;
use function memory_get_usage;

/**
 * FrankenPHP worker mode with `kernel.reset: false` (REQ-RUNTIME-001/003): one booted kernel serves many "requests";
 * nothing of a call survives on the services (a refused actor stays refused after a granted one, no memory growth).
 */
final class WorkerModeTest extends KernelTestCase
{
    #[Test]
    public function oneKernelServesManyRequestsWithoutLeakingState(): void
    {
        $this->boot([], ['no_debug' => true], 'ddd');
        $operations = $this->operations();
        $listener   = $this->listener();
        $logger     = $this->service('logger', RecordingLogger::class);
        $baseline   = 0;
        for ($request = 1; $request <= 60; ++$request) {
            $listener->grant = ['org', 'alice'];
            $listener->seen  = [];
            $logger->records = [];
            $draw            = $operations->configure(new DrawScope('team', 't' . $request), new ActorRef('org'));
            $operations->run(new DrawRequest($draw->id, [new ParticipantRef('p-alice'), new ParticipantRef('p-bob'), new ParticipantRef('p-carol')], new ActorRef('org')));
            self::assertSame(1, $operations->revealOwn($draw->id, new ActorRef('alice'))->version);

            $listener->grant = [];
            try {
                $operations->revealOwn($draw->id, new ActorRef('alice'));
                self::fail('A grant of the previous request survived.');
            } catch (AccessDeniedException) {
                self::addToAssertionCount(1);
            }
            gc_collect_cycles();
            if ($request === 10) {
                $baseline = memory_get_usage();
            }
        }
        self::assertLessThan(2 * 1024 * 1024, memory_get_usage() - $baseline, 'memory must not grow per request');
    }
}
