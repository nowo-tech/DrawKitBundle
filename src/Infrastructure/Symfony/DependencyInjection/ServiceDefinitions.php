<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Infrastructure\Symfony\DependencyInjection;

use Nowo\AuditKitBundle\ActionLog\ActionLogRecorderInterface;
use Nowo\DrawKitBundle\Application\AssignmentSampler;
use Nowo\DrawKitBundle\Application\DrawKitSettings;
use Nowo\DrawKitBundle\Application\DrawOperations;
use Nowo\DrawKitBundle\Application\DrawOperationsInterface;
use Nowo\DrawKitBundle\Bridge\AuditKit\AuditKitDrawAuditSink;
use Nowo\DrawKitBundle\Domain\Draw\DrawMode;
use Nowo\DrawKitBundle\Domain\Port\DrawAccessGateInterface;
use Nowo\DrawKitBundle\Domain\Port\DrawAuditSinkInterface;
use Nowo\DrawKitBundle\Domain\Port\DrawKitAccessCheckerInterface;
use Nowo\DrawKitBundle\Domain\Port\DrawScopeResolverInterface;
use Nowo\DrawKitBundle\Domain\Port\DrawStoreInterface;
use Nowo\DrawKitBundle\Domain\Port\IdGeneratorInterface;
use Nowo\DrawKitBundle\Domain\Port\ParticipantDirectoryInterface;
use Nowo\DrawKitBundle\Domain\Port\RandomSourceInterface;
use Nowo\DrawKitBundle\Domain\Port\WriteRunnerInterface;
use Nowo\DrawKitBundle\Infrastructure\Dbal\AfterCommit\AfterCommitBoundaryListener;
use Nowo\DrawKitBundle\Infrastructure\Dbal\AfterCommit\AfterCommitMiddleware;
use Nowo\DrawKitBundle\Infrastructure\Dbal\AfterCommit\AfterCommitQueue;
use Nowo\DrawKitBundle\Infrastructure\Dbal\ConnectionOnlyRegistry;
use Nowo\DrawKitBundle\Infrastructure\Dbal\DbalDrawStore;
use Nowo\DrawKitBundle\Infrastructure\Dbal\DbalWriteRunner;
use Nowo\DrawKitBundle\Infrastructure\Dbal\TableNames;
use Nowo\DrawKitBundle\Infrastructure\Doctrine\SchemaMetadataListener;
use Nowo\DrawKitBundle\Infrastructure\Random\CsprngRandomSource;
use Nowo\DrawKitBundle\Infrastructure\Support\AnyScopeResolver;
use Nowo\DrawKitBundle\Infrastructure\Support\IdentityParticipantDirectory;
use Nowo\DrawKitBundle\Infrastructure\Support\PsrLogAuditSink;
use Nowo\DrawKitBundle\Infrastructure\Support\UuidV7IdGenerator;
use Nowo\DrawKitBundle\Infrastructure\Symfony\Command\CommandSupport;
use Nowo\DrawKitBundle\Infrastructure\Symfony\Command\ForgetParticipantCommand;
use Nowo\DrawKitBundle\Infrastructure\Symfony\Command\PurgeCommand;
use Nowo\DrawKitBundle\Infrastructure\Symfony\Command\StatusCommand;
use Nowo\DrawKitBundle\Infrastructure\Symfony\Security\AllowAllDrawKitAccessChecker;
use Nowo\DrawKitBundle\Infrastructure\Symfony\Security\DenyAllDrawKitAccessChecker;
use Nowo\DrawKitBundle\Infrastructure\Symfony\Security\DrawKitGuard;
use Nowo\DrawKitBundle\Infrastructure\Symfony\Security\DrawKitVoter;
use Nowo\TransactionDoctrine\DoctrineTransactionRunner;
use Nowo\TransactionDoctrine\WriteUnit\WriteUnit;
use Nowo\TransactionDoctrine\WriteUnit\WriteUnitPolicy;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

use function class_exists;
use function interface_exists;
use function is_string;
use function sprintf;

/**
 * Registers the bundle's services from the processed configuration (contract section 14). Optional collaborators
 * (logger, event dispatcher, token storage, translator, AuditKit, SecurityBundle) are wired only when present.
 */
final class ServiceDefinitions
{
    /** Service and parameter prefix. */
    public const P = 'nowo_draw_kit.';

    /** Parameter naming the configured random source (checked by {@see Compiler\RandomSourcePass}). */
    public const RANDOM_SOURCE = self::P . 'random_source';

    /**
     * Registers the services.
     *
     * @param array<string, mixed> $config the processed configuration
     */
    public static function register(ContainerBuilder $container, array $config): void
    {
        /** @var array{one_per_scope: bool, default_mode: string, participant_directory: ?string, scope_resolver: ?string, cipher: ?string, random_source: ?string, doctrine: array{entity_manager: ?string, table_prefix: string, mapping: string}, transaction: array{max_replays: int}, limits: array{min_participants: int, max_participants: int, max_exclusions_per_participant: int, max_attempts: int, exact_max_participants: int, exact_cycle_max_participants: int}, retention: array{superseded_days: int}, security: array{access_checker: ?string, allow_unauthenticated: bool, organizer_can_view_all: bool}, audit: array{auditkit: bool, sink: ?string, log_level: string, log_reveals: bool}} $config */
        $logger = new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE);
        $events = new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE);
        $limits = $config['limits'];

        $container->setDefinition(DrawKitSettings::class, new Definition(DrawKitSettings::class, [
            $config['one_per_scope'],
            DrawMode::from($config['default_mode']),
            $limits['min_participants'],
            $limits['max_participants'],
            $limits['max_exclusions_per_participant'],
            $limits['max_attempts'],
            $limits['exact_max_participants'],
            $limits['exact_cycle_max_participants'],
            $config['retention']['superseded_days'],
            $config['security']['organizer_can_view_all'],
            $config['audit']['log_reveals'],
        ]));

        $container->setDefinition(CsprngRandomSource::class, new Definition(CsprngRandomSource::class));
        $container->setAlias(RandomSourceInterface::class, $config['random_source'] ?? CsprngRandomSource::class);
        $container->setParameter(self::RANDOM_SOURCE, $config['random_source']);
        $container->setDefinition(UuidV7IdGenerator::class, new Definition(UuidV7IdGenerator::class));
        $container->setAlias(IdGeneratorInterface::class, UuidV7IdGenerator::class);
        $container->setDefinition(IdentityParticipantDirectory::class, new Definition(IdentityParticipantDirectory::class));
        $container->setAlias(ParticipantDirectoryInterface::class, $config['participant_directory'] ?? IdentityParticipantDirectory::class);
        $container->setDefinition(AnyScopeResolver::class, new Definition(AnyScopeResolver::class));
        $container->setAlias(DrawScopeResolverInterface::class, $config['scope_resolver'] ?? AnyScopeResolver::class);

        self::storage($container, $config['doctrine'], $config['transaction']['max_replays'], $logger);
        self::security($container, $config['security']);
        self::audit($container, $config['audit'], $logger);

        $container->setDefinition(AssignmentSampler::class, new Definition(AssignmentSampler::class, [new Reference(RandomSourceInterface::class), new Reference(DrawKitSettings::class)]));
        $container->setDefinition(DrawOperations::class, (new Definition(DrawOperations::class, [
            new Reference(DrawStoreInterface::class),
            new Reference(WriteRunnerInterface::class),
            new Reference(AssignmentSampler::class),
            new Reference(DrawAccessGateInterface::class),
            new Reference(ParticipantDirectoryInterface::class),
            new Reference(DrawScopeResolverInterface::class),
            new Reference(DrawAuditSinkInterface::class),
            new Reference(IdGeneratorInterface::class),
            new Reference('clock'),
            new Reference(DrawKitSettings::class),
            $config['cipher'] !== null ? new Reference($config['cipher']) : null,
            $events,
            $logger,
            '%kernel.secret%',
        ]))->setPublic(true)->addTag('monolog.logger', ['channel' => 'draw_kit']));
        $container->setAlias(DrawOperationsInterface::class, DrawOperations::class)->setPublic(true);

        $container->setDefinition(CommandSupport::class, new Definition(CommandSupport::class, [new Reference('translator', ContainerInterface::NULL_ON_INVALID_REFERENCE)]));
        $operations = new Reference(DrawOperationsInterface::class);
        // REQ-SF-003: the commands carry #[AsCommand]; autoconfiguration registers them (no duplicate tag).
        $container->setDefinition(StatusCommand::class, (new Definition(StatusCommand::class, [$operations, new Reference(CommandSupport::class)]))->setAutoconfigured(true));
        $container->setDefinition(ForgetParticipantCommand::class, (new Definition(ForgetParticipantCommand::class, [$operations, new Reference(CommandSupport::class)]))->setAutoconfigured(true));
        $container->setDefinition(PurgeCommand::class, (new Definition(PurgeCommand::class, [$operations]))->setAutoconfigured(true));
    }

    /**
     * Entity manager, connection, tables, store, write unit, mapping listener.
     *
     * @param array{entity_manager: ?string, table_prefix: string, mapping: string} $doctrine
     */
    private static function storage(ContainerBuilder $container, array $doctrine, int $maxReplays, Reference $logger): void
    {
        $p       = self::P;
        $manager = $doctrine['entity_manager'];
        $container->setAlias($p . 'entity_manager', is_string($manager) && $manager !== '' ? sprintf('doctrine.orm.%s_entity_manager', $manager) : 'doctrine.orm.entity_manager');
        $container->setDefinition($p . 'connection', (new Definition('Doctrine\DBAL\Connection'))->setFactory([new Reference($p . 'entity_manager'), 'getConnection']));
        $container->setDefinition(TableNames::class, new Definition(TableNames::class, [$doctrine['table_prefix']]));
        $container->setDefinition(DbalDrawStore::class, new Definition(DbalDrawStore::class, [new Reference($p . 'connection'), new Reference(TableNames::class)]));
        $container->setAlias(DrawStoreInterface::class, DbalDrawStore::class);
        $container->setDefinition($p . 'write_unit', (new Definition(WriteUnit::class, [
            new Definition(ConnectionOnlyRegistry::class, [new Reference($p . 'connection')]),
            new Definition(WriteUnitPolicy::class, [$maxReplays]),
            null,
            new Reference('clock'),
            $logger,
            null,
            new Reference('nowo_transaction_doctrine.commit_ledger', ContainerInterface::NULL_ON_INVALID_REFERENCE),
        ]))->addTag('monolog.logger', ['channel' => 'draw_kit']));
        // Events and audit after the host's outermost commit when a unit joins a host transaction (REQ-ARCH-001 rule 7,
        // QDA-4). The middleware wraps the host's connections (the bundle's one is the entity manager's, not known by
        // name here); it only reports commits and rollbacks, and holds work only for the bundle's write runner.
        $container->setDefinition(AfterCommitQueue::class, (new Definition(AfterCommitQueue::class, [$logger]))
            ->addTag('kernel.reset', ['method' => 'reset'])
            ->addTag('monolog.logger', ['channel' => 'draw_kit']));
        $boundary = (new Definition(AfterCommitBoundaryListener::class, [new Reference(AfterCommitQueue::class)]))
            ->addTag('kernel.event_listener', ['event' => 'kernel.finish_request', 'method' => 'onFinishRequest', 'priority' => -1024])
            ->addTag('kernel.event_listener', ['event' => 'kernel.terminate', 'method' => 'onBoundary', 'priority' => -1024])
            ->addTag('kernel.event_listener', ['event' => 'console.terminate', 'method' => 'onBoundary', 'priority' => -1024]);
        foreach (['Symfony\Component\Messenger\Event\WorkerMessageHandledEvent', 'Symfony\Component\Messenger\Event\WorkerMessageFailedEvent'] as $event) {
            $boundary->addTag('kernel.event_listener', ['event' => $event, 'method' => 'onBoundary', 'priority' => -1024]);
        }
        $container->setDefinition(AfterCommitBoundaryListener::class, $boundary);
        $container->setDefinition(AfterCommitMiddleware::class, (new Definition(AfterCommitMiddleware::class, [new Reference(AfterCommitQueue::class)]))
            ->addTag('doctrine.middleware'));
        $container->setDefinition(DbalWriteRunner::class, new Definition(DbalWriteRunner::class, [
            new Reference($p . 'write_unit'),
            (new Definition(DoctrineTransactionRunner::class))->setFactory([DoctrineTransactionRunner::class, 'forConnection'])->setArguments([new Reference($p . 'connection'), 1, $logger]),
            new Reference($p . 'connection'),
            new Reference(AfterCommitQueue::class),
        ]));
        $container->setAlias(WriteRunnerInterface::class, DbalWriteRunner::class);
        $container->setDefinition(SchemaMetadataListener::class, (new Definition(SchemaMetadataListener::class, [$doctrine['table_prefix']]))
            ->addTag('doctrine.event_listener', ['event' => 'loadClassMetadata']));
    }

    /**
     * Checkers, guard, voter.
     *
     * @param array{access_checker: ?string, allow_unauthenticated: bool, organizer_can_view_all: bool} $security
     */
    private static function security(ContainerBuilder $container, array $security): void
    {
        $container->setDefinition(DenyAllDrawKitAccessChecker::class, new Definition(DenyAllDrawKitAccessChecker::class));
        $container->setDefinition(AllowAllDrawKitAccessChecker::class, new Definition(AllowAllDrawKitAccessChecker::class));
        $container->setAlias(DrawKitAccessCheckerInterface::class, match ($security['access_checker']) {
            null        => DenyAllDrawKitAccessChecker::class,
            'allow_all' => AllowAllDrawKitAccessChecker::class,
            default     => $security['access_checker'],
        });
        $container->setDefinition(DrawKitGuard::class, new Definition(DrawKitGuard::class, [
            new Reference(DrawKitAccessCheckerInterface::class),
            new Reference('event_dispatcher'),
            $security['organizer_can_view_all'],
            new Reference('security.token_storage', ContainerInterface::NULL_ON_INVALID_REFERENCE),
        ]))->setPublic(true);
        $container->setAlias(DrawAccessGateInterface::class, DrawKitGuard::class);
        if (class_exists(Voter::class)) {
            $container->setDefinition(DrawKitVoter::class, (new Definition(DrawKitVoter::class, [new Reference(DrawKitGuard::class)]))->addTag('security.voter'));
        }
    }

    /**
     * The audit sinks: the PSR-3 one, AuditKit's (switched on by {@see Compiler\AuditSinkPass} when its recorder
     * exists), or the host's `audit.sink`.
     *
     * @param array{auditkit: bool, sink: ?string, log_level: string, log_reveals: bool} $audit
     */
    private static function audit(ContainerBuilder $container, array $audit, Reference $logger): void
    {
        $container->setDefinition(PsrLogAuditSink::class, (new Definition(PsrLogAuditSink::class, [$logger, $audit['log_level']]))->addTag('monolog.logger', ['channel' => 'draw_kit']));
        $container->setAlias(DrawAuditSinkInterface::class, $audit['sink'] ?? PsrLogAuditSink::class);
        if ($audit['sink'] === null && $audit['auditkit'] && interface_exists(ActionLogRecorderInterface::class)) {
            $container->setDefinition(AuditKitDrawAuditSink::class, new Definition(AuditKitDrawAuditSink::class, [new Reference(ActionLogRecorderInterface::class)]));
        }
    }
}
