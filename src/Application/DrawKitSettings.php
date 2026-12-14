<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Application;

use Nowo\DrawKitBundle\Domain\Draw\DrawMode;

/**
 * The structural settings of the bundle (contract section 14), read-only for the whole process.
 *
 * REQ-RUNTIME-004: every setting is **env-only** (rule 6) and none is served from the database, so there is no settings
 * port: each one is a security or privacy control (who may see the pairs, the CPU bounds of a draw), deletes data
 * (`retention.superseded_days`), or decides the schema and the services (`one_per_scope`, the ports). The configuration
 * tree refuses an invalid value at container compile time, so each fails closed. {@see SETTINGS} lists them in code.
 */
final readonly class DrawKitSettings
{
    /**
     * Every env-style setting: key => [type, default, secret, env-only, reason] (REQ-RUNTIME-004 rule 5).
     */
    public const SETTINGS = [
        'one_per_scope'                         => ['bool', true, false, true, 'schema slot of the unique key (bootstrap)'],
        'default_mode'                          => ['derangement|single_cycle', 'derangement', false, true, 'what a draw guarantees (bootstrap)'],
        'limits.min_participants'               => ['int (2..500)', 2, false, true, 'security control (draw bounds)'],
        'limits.max_participants'               => ['int (2..5000)', 500, false, true, 'security control (CPU bound)'],
        'limits.max_exclusions_per_participant' => ['int (0..100)', 4, false, true, 'security control (CPU bound)'],
        'limits.max_attempts'                   => ['int (1..1000000)', 10000, false, true, 'security control (CPU bound)'],
        'limits.exact_max_participants'         => ['int (2..18)', 16, false, true, 'security control (memory and CPU bound)'],
        'limits.exact_cycle_max_participants'   => ['int (2..16)', 14, false, true, 'security control (memory and CPU bound)'],
        'retention.superseded_days'             => ['int (0..3650)', 30, false, true, 'deletes data (fails closed)'],
        'security.organizer_can_view_all'       => ['bool', false, false, true, 'privacy control (fails closed)'],
        'security.allow_unauthenticated'        => ['bool', false, false, true, 'security control'],
        'audit.log_reveals'                     => ['bool', true, false, true, 'security control (audit trail)'],
    ];

    /**
     * Builds the settings (defaults = the contract's defaults).
     */
    public function __construct(
        public bool $onePerScope = true,
        public DrawMode $defaultMode = DrawMode::Derangement,
        public int $minParticipants = 2,
        public int $maxParticipants = 500,
        public int $maxExclusionsPerParticipant = 4,
        public int $maxAttempts = 10_000,
        public int $exactMaxParticipants = 16,
        public int $exactCycleMaxParticipants = 14,
        public int $supersededDays = 30,
        public bool $organizerCanViewAll = false,
        public bool $logReveals = true,
        public int $purgeBatch = 500,
    ) {
    }
}
