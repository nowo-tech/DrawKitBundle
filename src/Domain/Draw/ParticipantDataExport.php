<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Domain\Draw;

/**
 * A person's data in the bundle (GDPR export, contract section 12): the current draws they give in with their own
 * recipient, and the draws they organized (created or drew). Read straight from the store: no access check and no
 * `revealed_at` change (the host's export flow decides who may download it).
 */
final readonly class ParticipantDataExport
{
    /**
     * Builds the export.
     *
     * @param list<ParticipantDrawData> $assignments
     * @param list<OrganizedDrawData> $organized
     */
    public function __construct(public array $assignments, public array $organized)
    {
    }
}
