<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Tests\Unit\Domain;

use Nowo\DrawKitBundle\Domain\Exception\InvalidValueException;
use Nowo\DrawKitBundle\Domain\Model\ActorRef;
use Nowo\DrawKitBundle\Domain\Model\DrawId;
use Nowo\DrawKitBundle\Domain\Model\DrawScope;
use Nowo\DrawKitBundle\Domain\Model\ExactText;
use Nowo\DrawKitBundle\Domain\Model\ExchangeDate;
use Nowo\DrawKitBundle\Domain\Model\IdempotencyKey;
use Nowo\DrawKitBundle\Domain\Model\Money;
use Nowo\DrawKitBundle\Domain\Model\ParticipantRef;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function str_repeat;

final class ValueObjectsTest extends TestCase
{
    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function exactTexts(): iterable
    {
        yield 'plain' => ['alice', true];
        yield 'uuid' => ['0193b8a0-0000-7000-8000-000000000001', true];
        yield 'unicode' => ['Ñandú', true];
        yield 'max length' => [str_repeat('a', 128), true];
        yield 'too long' => [str_repeat('a', 129), false];
        yield 'empty' => ['', false];
        yield 'leading space' => [' bob', false];
        yield 'trailing space' => ['bob ', false];
        yield 'trailing nbsp' => ["bob\u{00A0}", false];
        yield 'zero width space' => ["bo\u{200B}b", false];
        yield 'control' => ["bo\nb", false];
        yield 'invalid utf-8' => ["bo\xC3b", false];
    }

    #[Test]
    #[DataProvider('exactTexts')]
    public function exactTextIsCheckedByteForByte(string $value, bool $valid): void
    {
        self::assertSame($valid, ExactText::isValid($value, 128));
        if (!$valid) {
            $this->expectException(InvalidValueException::class);
            $this->expectExceptionMessage('Invalid participant reference.');
        }
        self::assertSame($value, (new ParticipantRef($value))->value);
    }

    #[Test]
    public function participantRefsCompareExactly(): void
    {
        $bob = new ParticipantRef('Bob');
        self::assertTrue($bob->equals(new ParticipantRef('Bob')));
        self::assertFalse($bob->equals(new ParticipantRef('bob')));
        self::assertSame('Bob', (string) $bob);
        self::assertFalse($bob->isErased());
        self::assertTrue((new ParticipantRef('erased:0193b8a0-0000-7000-8000-000000000001'))->isErased());
    }

    #[Test]
    public function actorRefs(): void
    {
        self::assertTrue(ActorRef::system()->isSystem());
        self::assertFalse((new ActorRef('alice'))->isSystem());
        self::assertSame('alice', (string) new ActorRef('alice'));
        $this->expectException(InvalidValueException::class);
        new ActorRef('');
    }

    #[Test]
    public function drawIds(): void
    {
        $id = new DrawId('0193b8a0-0000-7000-8000-000000000001');
        self::assertSame('0193b8a0-0000-7000-8000-000000000001', (string) $id);
        self::assertTrue($id->equals(new DrawId('0193b8a0-0000-7000-8000-000000000001')));
        self::assertFalse($id->equals(new DrawId('0193b8a0-0000-7000-8000-000000000002')));
        $this->expectException(InvalidValueException::class);
        new DrawId('0193B8A0-0000-7000-8000-000000000001');
    }

    #[Test]
    public function drawScopes(): void
    {
        $scope = new DrawScope('plan', 'p-1');
        self::assertSame('plan:p-1', (string) $scope);
        self::assertTrue($scope->equals(new DrawScope('plan', 'p-1')));
        self::assertFalse($scope->equals(new DrawScope('plan', 'p-2')));
        self::assertFalse($scope->equals(new DrawScope('group', 'p-1')));
        foreach ([['Plan', 'x'], ['plan', ' x'], ['1plan', 'x']] as [$kind, $id]) {
            try {
                new DrawScope($kind, $id);
                self::fail('Accepted an invalid scope.');
            } catch (InvalidValueException) {
                self::addToAssertionCount(1);
            }
        }
    }

    #[Test]
    public function money(): void
    {
        $money = new Money(2500, 'EUR');
        self::assertSame([2500, 'EUR'], [$money->minor, $money->currency]);
        self::assertSame(Money::MAX_MINOR, (new Money(Money::MAX_MINOR, 'USD'))->minor);
        foreach ([[-1, 'EUR'], [Money::MAX_MINOR + 1, 'EUR'], [1, 'eur'], [1, 'EURO']] as [$minor, $currency]) {
            try {
                new Money($minor, $currency);
                self::fail('Accepted an invalid budget.');
            } catch (InvalidValueException) {
                self::addToAssertionCount(1);
            }
        }
    }

    #[Test]
    public function exchangeDates(): void
    {
        self::assertSame('2026-12-24', (string) new ExchangeDate('2026-12-24'));
        foreach (['2026-02-30', '2026-12-24 10:00', '24/12/2026', ''] as $value) {
            try {
                new ExchangeDate($value);
                self::fail('Accepted an invalid date.');
            } catch (InvalidValueException) {
                self::addToAssertionCount(1);
            }
        }
    }

    #[Test]
    public function idempotencyKeys(): void
    {
        self::assertSame('req-1', (new IdempotencyKey('req-1'))->value);
        $this->expectException(InvalidValueException::class);
        new IdempotencyKey(' req-1');
    }

    #[Test]
    public function exactTextAssertReturnsTheValue(): void
    {
        self::assertSame('x', ExactText::assert('x', 1, 'rule'));
        $this->expectExceptionMessage('rule');
        ExactText::assert('xy', 1, 'rule');
    }
}
