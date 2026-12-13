<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Tests\Unit\Application;

use Nowo\DrawKitBundle\Application\ParticipantGraph;
use Nowo\DrawKitBundle\Domain\Draw\ExclusionSet;
use Nowo\DrawKitBundle\Domain\Model\ParticipantRef;

use function sprintf;

/**
 * Graph helpers of the application tests: participants p0…p(n-1) (canonical order = index order up to 10) and
 * exclusions by index.
 */
final class GraphFactory
{
    /**
     * @return list<ParticipantRef>
     */
    public static function refs(int $n): array
    {
        $refs = [];
        for ($i = 0; $i < $n; ++$i) {
            $refs[] = new ParticipantRef(sprintf('p%02d', $i));
        }

        return $refs;
    }

    /**
     * @param list<array{int, int}> $forbidden directed giver → recipient pairs by index
     */
    public static function graph(int $n, array $forbidden = []): ParticipantGraph
    {
        $refs = self::refs($n);
        $set  = ExclusionSet::none();
        foreach ($forbidden as [$giver, $recipient]) {
            $set = $set->with($refs[$giver], $refs[$recipient]);
        }

        return ParticipantGraph::build($refs, $set);
    }

    /**
     * Couples (0,1), (2,3), … excluded both ways.
     *
     * @return list<array{int, int}>
     */
    public static function couples(int $n): array
    {
        $pairs = [];
        for ($i = 0; $i + 1 < $n; $i += 2) {
            $pairs[] = [$i, $i + 1];
            $pairs[] = [$i + 1, $i];
        }

        return $pairs;
    }
}
