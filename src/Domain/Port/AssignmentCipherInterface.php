<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Domain\Port;

use Nowo\DrawKitBundle\Domain\Model\ParticipantRef;

/**
 * Optional encryption of the stored recipient (Q-DK-4, contract section 11): `cipher: <service id>`. The bundle ships
 * no implementation in 0.1 (a DoctrineEncrypt / Vault bridge is planned for 0.2). The context is
 * `draw|version|giver` and must be bound as associated data (AEAD), so a sealed value moved to another row fails to
 * open. A sealed value is at most 255 bytes of printable ASCII (base64 or similar).
 */
interface AssignmentCipherInterface
{
    /**
     * Seals the recipient for the row identified by `$context`.
     */
    public function seal(ParticipantRef $recipient, string $context): string;

    /**
     * Opens a sealed recipient; throws when the value or the context does not match.
     */
    public function open(string $sealed, string $context): ParticipantRef;
}
