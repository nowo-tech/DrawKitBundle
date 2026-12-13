<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Application;

use LogicException;
use Nowo\DrawKitBundle\Domain\Draw\DrawMode;

use function count;

/**
 * The post-conditions of a sample, asserted before anything is persisted (contract section 6.4): a bijection, no self
 * pair, no excluded pair, one single cycle in that mode. A violation is a bug: `LogicException`, nothing written.
 */
final class AssignmentVerifier
{
    /**
     * Asserts the post-conditions.
     *
     * @param array<int, int> $recipients
     *
     * @throws LogicException
     */
    public function verify(ParticipantGraph $graph, DrawMode $mode, array $recipients): void
    {
        $n = $graph->size;
        if (count($recipients) !== $n) {
            throw new LogicException('Draw post-condition failed: not one recipient per giver.');
        }
        $seen = [];
        foreach ($recipients as $giver => $recipient) {
            if ($recipient < 0 || $recipient >= $n || isset($seen[$recipient])) {
                throw new LogicException('Draw post-condition failed: not a bijection.');
            }
            $seen[$recipient] = true;
            if (!$graph->allowed($giver, $recipient)) {
                throw new LogicException('Draw post-condition failed: a self or excluded pair.');
            }
        }
        if ($mode === DrawMode::SingleCycle) {
            $length = 1;
            for ($at = $recipients[0]; $at !== 0; $at = $recipients[$at]) {
                ++$length;
            }
            if ($length !== $n) {
                throw new LogicException('Draw post-condition failed: not a single cycle.');
            }
        }
    }
}
