<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Domain\Draw;

use Countable;
use Nowo\DrawKitBundle\Domain\Model\ParticipantRef;

use function array_values;
use function count;

/**
 * The exclusions of a run (contract section 5.2), directed; {@see symmetric()} adds both directions (couples). Duplicates
 * collapse. Never stored: only its digest is (Q-DK-9).
 */
final readonly class ExclusionSet implements Countable
{
    /** @var list<Exclusion> */
    public array $exclusions;

    /**
     * @param iterable<Exclusion> $exclusions
     */
    public function __construct(iterable $exclusions = [])
    {
        $unique = [];
        foreach ($exclusions as $exclusion) {
            $unique[$exclusion->giver->value . "\n" . $exclusion->forbiddenRecipient->value] = $exclusion;
        }
        $this->exclusions = array_values($unique);
    }

    /**
     * No exclusion.
     */
    public static function none(): self
    {
        return new self();
    }

    /**
     * A copy with the giver → recipient exclusion added.
     */
    public function with(ParticipantRef $giver, ParticipantRef $forbiddenRecipient): self
    {
        return new self([...$this->exclusions, new Exclusion($giver, $forbiddenRecipient)]);
    }

    /**
     * A copy with both directions between `$a` and `$b` excluded.
     */
    public function symmetric(ParticipantRef $a, ParticipantRef $b): self
    {
        return new self([...$this->exclusions, new Exclusion($a, $b), new Exclusion($b, $a)]);
    }

    /**
     * The number of directed exclusions.
     */
    public function count(): int
    {
        return count($this->exclusions);
    }
}
