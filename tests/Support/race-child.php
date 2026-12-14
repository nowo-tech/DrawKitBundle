<?php

declare(strict_types=1);

/*
 * The second process of the race tests (QDA-5): runs one operation through the production write runner on its own
 * connection, holding its transaction open after a chosen step (tests/Fixtures/HoldingStore.php), and prints
 * `RESULT <json>`. Input: one JSON argument (action, draw, people, expected, confirm, key, scope, hold_after, hold_ms,
 * deadlock_on).
 */

use Nowo\DrawKitBundle\Application\AssignmentSampler;
use Nowo\DrawKitBundle\Application\DrawKitSettings;
use Nowo\DrawKitBundle\Application\DrawOperations;
use Nowo\DrawKitBundle\Domain\Draw\DrawRequest;
use Nowo\DrawKitBundle\Domain\Model\ActorRef;
use Nowo\DrawKitBundle\Domain\Model\DrawId;
use Nowo\DrawKitBundle\Domain\Model\DrawScope;
use Nowo\DrawKitBundle\Domain\Model\IdempotencyKey;
use Nowo\DrawKitBundle\Domain\Model\ParticipantRef;
use Nowo\DrawKitBundle\Infrastructure\Dbal\DbalDrawStore;
use Nowo\DrawKitBundle\Infrastructure\Dbal\TableNames;
use Nowo\DrawKitBundle\Infrastructure\Random\CsprngRandomSource;
use Nowo\DrawKitBundle\Infrastructure\Support\AnyScopeResolver;
use Nowo\DrawKitBundle\Infrastructure\Support\IdentityParticipantDirectory;
use Nowo\DrawKitBundle\Infrastructure\Support\UuidV7IdGenerator;
use Nowo\DrawKitBundle\Tests\Fixtures\HoldingStore;
use Nowo\DrawKitBundle\Tests\Fixtures\RecordingAuditSink;
use Nowo\DrawKitBundle\Tests\Fixtures\ScriptedGate;
use Nowo\DrawKitBundle\Tests\Support\TestDatabase;
use Symfony\Component\Clock\NativeClock;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

/** @var array{action: string, draw?: string, people?: list<string>, expected?: int, confirm?: bool, key?: string|null, scope?: string, hold_after: string, hold_ms: int, deadlock_on?: string|null} $input */
$input      = json_decode((string) ($argv[1] ?? '{}'), true, 8, \JSON_THROW_ON_ERROR);
$connection = TestDatabase::connection();
$connection->executeStatement(TestDatabase::family($connection) === 'postgresql' ? "SET lock_timeout = '20s'" : 'SET SESSION innodb_lock_wait_timeout = 20');
$store      = new HoldingStore(new DbalDrawStore($connection, new TableNames()), $input['hold_after'], $input['hold_ms'], $connection, $input['deadlock_on'] ?? null);
$settings   = new DrawKitSettings();
$operations = new DrawOperations(
    $store,
    TestDatabase::writer($connection),
    new AssignmentSampler(new CsprngRandomSource(), $settings),
    new ScriptedGate(['org' => ['*'], 'a' => ['*'], 'b' => ['*'], 'c' => ['*']]),
    new IdentityParticipantDirectory(),
    new AnyScopeResolver(),
    new RecordingAuditSink(),
    new UuidV7IdGenerator(),
    new NativeClock(),
    $settings,
    digestSecret: 'draw-kit-test',
);
$people = array_map(static fn (string $name): ParticipantRef => new ParticipantRef($name), $input['people'] ?? []);
$actor  = new ActorRef('org');

try {
    $result = match ($input['action']) {
        'configure' => ['draw' => $operations->configure(new DrawScope('plan', $input['scope'] ?? 'plan-1'), $actor)->id->value],
        'run'       => (static function () use ($operations, $input, $people, $actor): array {
            $key = $input['key'] ?? null;
            $run = $operations->run(new DrawRequest(new DrawId((string) ($input['draw'] ?? '')), $people, $actor, $input['expected'] ?? 0, $input['confirm'] ?? false, idempotencyKey: $key !== null ? new IdempotencyKey($key) : null));

            return ['version' => $run->version, 'replayed' => $run->replayed];
        })(),
        default => throw new InvalidArgumentException('Unknown action.'),
    };
    echo 'RESULT ' . json_encode($result + ['locks' => $store->locks], \JSON_THROW_ON_ERROR) . "\n";
} catch (Throwable $e) {
    echo 'RESULT ' . json_encode(['error' => $e::class, 'locks' => $store->locks], \JSON_THROW_ON_ERROR) . "\n";
}
