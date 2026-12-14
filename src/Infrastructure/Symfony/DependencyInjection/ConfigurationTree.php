<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Infrastructure\Symfony\DependencyInjection;

use Nowo\DrawKitBundle\Domain\Draw\DrawMode;
use Psr\Log\LogLevel;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Builder\NodeBuilder;

use function is_array;
use function is_string;
use function preg_match;

/**
 * The strict configuration tree of `nowo_draw_kit` (contract section 14, REQ-SF-006). Unknown keys are refused; ranges
 * and cross-field rules fail the container build. Every setting is structural (REQ-RUNTIME-004: none switchable at
 * runtime in 0.1).
 */
final class ConfigurationTree
{
    /** PSR-3 levels accepted by `audit.log_level`. */
    private const LEVELS = [LogLevel::DEBUG, LogLevel::INFO, LogLevel::NOTICE, LogLevel::WARNING, LogLevel::ERROR, LogLevel::CRITICAL, LogLevel::ALERT, LogLevel::EMERGENCY];

    /**
     * Defines the tree under the root node.
     */
    public static function define(ArrayNodeDefinition $root): void
    {
        $children = $root->children();
        $children
            ->booleanNode('one_per_scope')
                ->info('One draw per scope (Q-DK-7); false allows several (e.g. a yearly series).')
                ->defaultTrue()
            ->end()
            ->enumNode('default_mode')
                ->info('Mode of new draws (Q-DK-1): derangement (uniform over every valid assignment) or single_cycle.')
                ->values([DrawMode::Derangement->value, DrawMode::SingleCycle->value])
                ->defaultValue(DrawMode::Derangement->value)
            ->end()
            ->scalarNode('participant_directory')
                ->info('Service implementing ParticipantDirectoryInterface (actor → participant, membership); null = identity.')
                ->defaultNull()
            ->end()
            ->scalarNode('scope_resolver')
                ->info('Service implementing DrawScopeResolverInterface; null = every well-formed scope exists.')
                ->defaultNull()
            ->end()
            ->scalarNode('cipher')
                ->info('Service implementing AssignmentCipherInterface (Q-DK-4); null = recipients stored as plain refs.')
                ->defaultNull()
            ->end()
            ->scalarNode('random_source')
                ->info('Tests only: a RandomSourceInterface service; any non-CSPRNG source is refused outside kernel.environment test.')
                ->defaultNull()
            ->end();
        self::doctrine($children);
        self::limits($children);
        self::security($children);
        self::audit($children);
        $children->end();

        $root
            ->validate()
                ->ifTrue(static function (mixed $config): bool {
                    $security = is_array($config) && is_array($config['security'] ?? null) ? $config['security'] : [];

                    return ($security['access_checker'] ?? null) === 'allow_all' && ($security['allow_unauthenticated'] ?? false) !== true;
                })
                ->thenInvalid('nowo_draw_kit.security.access_checker: allow_all needs allow_unauthenticated: true (demos only).')
            ->end();
    }

    /**
     * `doctrine` (entity manager, table prefix, mapping) and `transaction`.
     */
    private static function doctrine(NodeBuilder $children): void
    {
        $children
            ->arrayNode('doctrine')
                ->addDefaultsIfNotSet()
                ->children()
                    ->scalarNode('entity_manager')
                        ->info('Entity manager whose connection holds the tables (null = the default one).')
                        ->defaultNull()
                    ->end()
                    ->scalarNode('table_prefix')
                        ->info('Prefix of the tables (<prefix>draw, <prefix>draw_version, <prefix>draw_assignment).')
                        ->defaultValue('nowo_')
                        ->validate()
                            ->ifTrue(static fn (mixed $prefix): bool => !is_string($prefix) || preg_match('/\A([a-z][a-z0-9_]{0,15})?\z/', $prefix) !== 1)
                            ->thenInvalid('nowo_draw_kit.doctrine.table_prefix must match ^[a-z][a-z0-9_]{0,15}$ or be empty.')
                        ->end()
                    ->end()
                    ->enumNode('mapping')
                        ->info('Read-only mapping of the tables: xml (default) or attribute.')
                        ->values(['xml', 'attribute'])
                        ->defaultValue('xml')
                    ->end()
                ->end()
            ->end()
            ->arrayNode('transaction')
                ->addDefaultsIfNotSet()
                ->children()
                    ->integerNode('max_replays')
                        ->info('Attempts of a write unit after a deadlock / lock wait timeout (CONFLICT_001 after the last).')
                        ->min(1)->max(10)->defaultValue(3)
                    ->end()
                ->end()
            ->end();
    }

    /**
     * `limits` and `retention`.
     */
    private static function limits(NodeBuilder $children): void
    {
        $children
            ->arrayNode('limits')
                ->addDefaultsIfNotSet()
                ->children()
                    ->integerNode('min_participants')->info('Smallest group (Q-DK-5: 2; n ≤ 3 results are flagged inferable).')->min(2)->max(500)->defaultValue(2)->end()
                    ->integerNode('max_participants')->info('Largest group (DoS bound).')->min(2)->max(5000)->defaultValue(500)->end()
                    ->integerNode('max_exclusions_per_participant')->info('Directed exclusions allowed per participant (total ≤ this × n).')->min(0)->max(100)->defaultValue(4)->end()
                    ->integerNode('max_attempts')->info('Rejection-sampling attempts before the exact sampler (Q-DK-2).')->min(1)->max(1_000_000)->defaultValue(10_000)->end()
                    ->integerNode('exact_max_participants')->info('Largest group of the exact derangement sampler (O(2ⁿ·n)).')->min(2)->max(18)->defaultValue(16)->end()
                    ->integerNode('exact_cycle_max_participants')->info('Largest group of the exact single-cycle sampler (O(2ⁿ·n²)).')->min(2)->max(16)->defaultValue(14)->end()
                ->end()
                ->validate()
                    ->ifTrue(static fn (array $limits): bool => $limits['min_participants'] > $limits['max_participants'])
                    ->thenInvalid('nowo_draw_kit.limits: min_participants must not exceed max_participants.')
                ->end()
            ->end()
            ->arrayNode('retention')
                ->addDefaultsIfNotSet()
                ->children()
                    ->integerNode('superseded_days')->info('Days a superseded version is kept before nowo:draw-kit:purge deletes it (Q-DK-9).')->min(0)->max(3650)->defaultValue(30)->end()
                ->end()
            ->end();
    }

    /**
     * `security`.
     */
    private static function security(NodeBuilder $children): void
    {
        $children
            ->arrayNode('security')
                ->addDefaultsIfNotSet()
                ->children()
                    ->scalarNode('access_checker')
                        ->info('Service implementing DrawKitAccessCheckerInterface (required in production); null = deny everything; allow_all = demos only.')
                        ->defaultNull()
                    ->end()
                    ->booleanNode('allow_unauthenticated')
                        ->info('Demos only: allows access_checker: allow_all.')
                        ->defaultFalse()
                    ->end()
                    ->booleanNode('organizer_can_view_all')
                        ->info('Q-DK-3: only then can the checker grant DRAW_VIEW_ALL (every view audited).')
                        ->defaultFalse()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * `audit`.
     */
    private static function audit(NodeBuilder $children): void
    {
        $children
            ->arrayNode('audit')
                ->addDefaultsIfNotSet()
                ->children()
                    ->booleanNode('auditkit')
                        ->info('Record audit entries in AuditKit\'s action log when nowo-tech/audit-kit-bundle is installed.')
                        ->defaultTrue()
                    ->end()
                    ->scalarNode('sink')
                        ->info('Service implementing DrawAuditSinkInterface (overrides the PSR-3 / AuditKit sinks).')
                        ->defaultNull()
                    ->end()
                    ->enumNode('log_level')
                        ->info('Level of the PSR-3 audit sink.')
                        ->values(self::LEVELS)
                        ->defaultValue(LogLevel::NOTICE)
                    ->end()
                    ->booleanNode('log_reveals')
                        ->info('Log every reveal at info (draw id, version, first reveal; Q-DK-6). Reveals are never audited.')
                        ->defaultTrue()
                    ->end()
                ->end()
            ->end();
    }
}
