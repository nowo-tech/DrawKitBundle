<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Tests\Unit\Domain;

use Nowo\DrawKitBundle\Domain\Exception\AccessDeniedException;
use Nowo\DrawKitBundle\Domain\Exception\DrawKitException;
use Nowo\DrawKitBundle\Domain\Exception\DrawNotFoundException;
use Nowo\DrawKitBundle\Domain\Exception\DrawTooConstrainedException;
use Nowo\DrawKitBundle\Domain\Exception\IdempotencyKeyReusedException;
use Nowo\DrawKitBundle\Domain\Exception\InfeasibleDrawException;
use Nowo\DrawKitBundle\Domain\Exception\InvalidParticipantsException;
use Nowo\DrawKitBundle\Domain\Exception\InvalidValueException;
use Nowo\DrawKitBundle\Domain\Exception\NoAssignmentException;
use Nowo\DrawKitBundle\Domain\Exception\NotEnoughParticipantsException;
use Nowo\DrawKitBundle\Domain\Exception\RedrawNotConfirmedException;
use Nowo\DrawKitBundle\Domain\Exception\StaleDrawVersionException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ExceptionsTest extends TestCase
{
    #[Test]
    public function everyFailureHasAStableCodeStatusAndKey(): void
    {
        /** @var list<array{DrawKitException, string, int}> $expected */
        $expected = [
            [new InvalidValueException('Invalid participant reference.'), 'DRAW_000', 422],
            [new NotEnoughParticipantsException(), 'DRAW_001', 422],
            [new InvalidParticipantsException(), 'DRAW_002', 422],
            [new InfeasibleDrawException(), 'DRAW_003', 422],
            [new DrawTooConstrainedException(), 'DRAW_004', 422],
            [new RedrawNotConfirmedException(), 'DRAW_005', 409],
            [new StaleDrawVersionException(), 'DRAW_006', 412],
            [new NoAssignmentException(), 'DRAW_007', 404],
            [new IdempotencyKeyReusedException(), 'DRAW_008', 409],
            [new DrawNotFoundException(), 'ACCESS_001', 404],
            [new AccessDeniedException(), 'ACCESS_002', 403],
        ];
        foreach ($expected as [$exception, $code, $status]) {
            self::assertSame($code, $exception->errorCode());
            self::assertSame($status, $exception->httpStatus());
            self::assertSame('draw_kit.error.' . $code, $exception->messageKey());
            self::assertNotSame('', $exception->getMessage());
        }
        self::assertSame('Invalid participants or exclusions.', (new InvalidParticipantsException())->getMessage());
        self::assertSame('Too many exclusions.', (new InvalidParticipantsException('Too many exclusions.'))->getMessage());
    }
}
