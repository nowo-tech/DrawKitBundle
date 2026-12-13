<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Tests\Unit\Application;

use LogicException;
use Nowo\DrawKitBundle\Application\AssignmentVerifier;
use Nowo\DrawKitBundle\Domain\Draw\DrawMode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class AssignmentVerifierTest extends TestCase
{
    /**
     * @return iterable<string, array{array<int, int>, DrawMode, string}>
     */
    public static function violations(): iterable
    {
        yield 'missing giver' => [[1, 2, 0], DrawMode::Derangement, 'not one recipient per giver'];
        yield 'duplicate recipient' => [[1, 0, 0, 2], DrawMode::Derangement, 'not a bijection'];
        yield 'out of range' => [[1, 2, 3, 4], DrawMode::Derangement, 'not a bijection'];
        yield 'self pair' => [[0, 2, 3, 1], DrawMode::Derangement, 'a self or excluded pair'];
        yield 'excluded pair' => [[3, 0, 1, 2], DrawMode::Derangement, 'a self or excluded pair'];
        yield 'two cycles' => [[1, 0, 3, 2], DrawMode::SingleCycle, 'not a single cycle'];
    }

    /**
     * @param array<int, int> $recipients
     */
    #[Test]
    #[DataProvider('violations')]
    public function violationsAreBugs(array $recipients, DrawMode $mode, string $message): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($message);
        (new AssignmentVerifier())->verify(GraphFactory::graph(4, [[0, 3]]), $mode, $recipients);
    }

    #[Test]
    public function validAssignmentsPass(): void
    {
        $verifier = new AssignmentVerifier();
        $verifier->verify(GraphFactory::graph(4), DrawMode::Derangement, [1, 0, 3, 2]);
        $verifier->verify(GraphFactory::graph(4), DrawMode::SingleCycle, [1, 2, 3, 0]);
        $this->addToAssertionCount(2);
    }
}
