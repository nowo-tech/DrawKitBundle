<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Tests\Fixtures;

use InvalidArgumentException;
use Nowo\DrawKitBundle\Domain\Model\ParticipantRef;
use Nowo\DrawKitBundle\Domain\Port\AssignmentCipherInterface;

use function base64_decode;
use function base64_encode;
use function explode;
use function hash_equals;
use function sha1;

/**
 * A reversible test "cipher" binding the context: `base64(recipient).sha1(context)`. Refuses a value moved to another
 * row. Not encryption: tests only.
 */
final class PrefixCipher implements AssignmentCipherInterface
{
    public function seal(ParticipantRef $recipient, string $context): string
    {
        return base64_encode($recipient->value) . '.' . sha1($context);
    }

    public function open(string $sealed, string $context): ParticipantRef
    {
        $parts = explode('.', $sealed, 2);
        if (!isset($parts[1]) || !hash_equals(sha1($context), $parts[1])) {
            throw new InvalidArgumentException('Sealed value does not match its row.');
        }

        return new ParticipantRef((string) base64_decode($parts[0], true));
    }
}
