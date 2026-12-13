<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Application;

use Nowo\DrawKitBundle\Domain\Draw\ExclusionSet;
use Nowo\DrawKitBundle\Domain\Exception\InvalidParticipantsException;
use Nowo\DrawKitBundle\Domain\Model\ParticipantRef;

use function count;
use function hash;
use function implode;
use function sort;

use const SORT_STRING;

/**
 * The participants in canonical order (sorted by bytes, so a result never depends on the input order) and the allowed
 * giver → recipient pairs by index: everybody but oneself and the excluded recipients (contract section 6.2).
 */
final readonly class ParticipantGraph
{
    /** Number of participants. */
    public int $size;

    /**
     * @param list<ParticipantRef> $participants sorted by bytes, unique
     * @param array<int, true> $forbidden `giver * size + recipient` of every excluded pair
     */
    private function __construct(public array $participants, public array $forbidden)
    {
        $this->size = count($participants);
    }

    /**
     * Builds the graph; refuses duplicates and exclusions naming a non-participant or oneself (DRAW_002).
     *
     * @param list<ParticipantRef> $participants
     *
     * @throws InvalidParticipantsException
     */
    public static function build(array $participants, ExclusionSet $exclusions): self
    {
        $values = [];
        foreach ($participants as $participant) {
            $values[] = $participant->value;
        }
        sort($values, SORT_STRING);
        $index  = [];
        $sorted = [];
        foreach ($values as $position => $value) {
            if (isset($index[$value])) {
                throw new InvalidParticipantsException('Participants must be unique.');
            }
            $index[$value] = $position;
            $sorted[]      = new ParticipantRef($value);
        }
        $n         = count($sorted);
        $forbidden = [];
        foreach ($exclusions->exclusions as $exclusion) {
            $giver     = $index[$exclusion->giver->value] ?? null;
            $recipient = $index[$exclusion->forbiddenRecipient->value] ?? null;
            if ($giver === null || $recipient === null) {
                throw new InvalidParticipantsException('An exclusion names someone who is not a participant.');
            }
            if ($giver === $recipient) {
                throw new InvalidParticipantsException('A participant cannot be excluded from themself.');
            }
            $forbidden[$giver * $n + $recipient] = true;
        }

        return new self($sorted, $forbidden);
    }

    /**
     * Whether giver `$giver` may draw recipient `$recipient` (indexes).
     */
    public function allowed(int $giver, int $recipient): bool
    {
        return $giver !== $recipient && !isset($this->forbidden[$giver * $this->size + $recipient]);
    }

    /**
     * Whether there is no exclusion at all.
     */
    public function hasExclusions(): bool
    {
        return $this->forbidden !== [];
    }

    /**
     * SHA-256 (hex) of the sorted participant refs, one per line.
     */
    public function participantsDigest(): string
    {
        $values = [];
        foreach ($this->participants as $participant) {
            $values[] = $participant->value;
        }

        return hash('sha256', implode("\n", $values));
    }

    /**
     * SHA-256 (hex) of the sorted directed exclusions (`giver index → recipient index` in canonical order).
     */
    public function exclusionsDigest(): string
    {
        $pairs = [];
        for ($giver = 0; $giver < $this->size; ++$giver) {
            for ($recipient = 0; $recipient < $this->size; ++$recipient) {
                if (isset($this->forbidden[$giver * $this->size + $recipient])) {
                    $pairs[] = $this->participants[$giver]->value . "\n" . $this->participants[$recipient]->value;
                }
            }
        }

        return hash('sha256', implode("\n\n", $pairs));
    }
}
