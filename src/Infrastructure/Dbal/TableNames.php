<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Infrastructure\Dbal;

/**
 * The bundle's table names with the configured prefix (`doctrine.table_prefix`, default `nowo_`, REQ-ORM-002): the
 * DBAL store and the Doctrine mapping listener both use it, so the prefix is never dead configuration.
 */
final readonly class TableNames
{
    /** Base name of the draws. */
    public const DRAW = 'draw';

    /** Base name of the versions. */
    public const VERSION = 'draw_version';

    /** Base name of the assignments. */
    public const ASSIGNMENT = 'draw_assignment';

    /**
     * @param string $prefix `^[a-z][a-z0-9_]{0,15}$` or empty (checked by the configuration)
     */
    public function __construct(public string $prefix = 'nowo_')
    {
    }

    /**
     * The prefixed draw table.
     */
    public function draw(): string
    {
        return $this->prefix . self::DRAW;
    }

    /**
     * The prefixed version table.
     */
    public function version(): string
    {
        return $this->prefix . self::VERSION;
    }

    /**
     * The prefixed assignment table.
     */
    public function assignment(): string
    {
        return $this->prefix . self::ASSIGNMENT;
    }
}
