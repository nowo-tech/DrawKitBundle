<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Application;

use LogicException;
use Nowo\DrawKitBundle\Domain\Model\ParticipantRef;
use SensitiveParameter;

use function hash_hmac;
use function implode;
use function sort;

use const SORT_STRING;

/**
 * The keyed digests a version stores (QDA-3): HMAC-SHA-256 under a key derived from the host's secret, so a stored
 * digest of guessable refs (account ids, e-mails) cannot be reversed by hashing candidates. Only compared for the
 * idempotency check of a replay; never shown.
 */
final class Digests
{
    /** Context of the key derivation. */
    private const CONTEXT = 'nowo_draw_kit|digest|v1';

    /**
     * The digest key derived from the host's secret (`kernel.secret`).
     *
     * @throws LogicException when the secret is empty: the digests of guessable refs would be brute-forceable (QDA-v-4)
     */
    public static function key(#[SensitiveParameter] string $secret): string
    {
        if ($secret === '') {
            throw new LogicException('Draw kit needs a non-empty kernel.secret (framework.secret, usually APP_SECRET) to key the stored digests.');
        }

        return hash_hmac('sha256', self::CONTEXT, $secret);
    }

    /**
     * HMAC-SHA-256 (hex) of the participant refs sorted by bytes, one per line.
     *
     * @param list<ParticipantRef> $participants
     */
    public static function participants(array $participants, string $key): string
    {
        $values = [];
        foreach ($participants as $participant) {
            $values[] = $participant->value;
        }
        sort($values, SORT_STRING);

        return self::hmac(implode("\n", $values), $key);
    }

    /**
     * HMAC-SHA-256 (hex) of `$data`.
     */
    public static function hmac(string $data, string $key): string
    {
        return hash_hmac('sha256', $data, $key);
    }
}
