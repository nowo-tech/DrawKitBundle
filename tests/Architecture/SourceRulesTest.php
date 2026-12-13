<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Tests\Architecture;

use FilesystemIterator;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

use function dirname;
use function file_get_contents;
use function in_array;
use function is_array;
use function str_ends_with;
use function strtolower;
use function token_get_all;

use const T_DOUBLE_COLON;
use const T_FUNCTION;
use const T_NEW;
use const T_NULLSAFE_OBJECT_OPERATOR;
use const T_OBJECT_OPERATOR;
use const T_STRING;
use const T_WHITESPACE;

/**
 * Source rules of `src/` (contract sections 5 and 13): randomness only through `random_int()` in the CSPRNG source (no
 * `rand`, `mt_rand`, `shuffle`, `array_rand`, `uniqid`, `lcg_value`, `str_shuffle`), and DBAL-only writes (no
 * `persist`, `flush`, `clear`, `resetManager` calls, REQ-RUNTIME-003).
 */
final class SourceRulesTest extends TestCase
{
    /** Functions that are not a CSPRNG. */
    private const WEAK_RANDOM = ['rand', 'mt_rand', 'mt_srand', 'srand', 'shuffle', 'str_shuffle', 'array_rand', 'uniqid', 'lcg_value', 'mt_getrandmax', 'getrandmax'];

    /** ORM write and reset methods. */
    private const ORM_WRITES = ['persist', 'flush', 'clear', 'resetmanager'];

    #[Test]
    public function sourcesUseNoWeakRandomnessAndNoOrmWrites(): void
    {
        $violations = [];
        $randomInt  = [];
        $files      = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2) . '/src', FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (!$file instanceof SplFileInfo || !str_ends_with($file->getFilename(), '.php')) {
                continue;
            }
            $tokens   = token_get_all((string) file_get_contents($file->getPathname()));
            $previous = null;
            foreach ($tokens as $index => $token) {
                if (!is_array($token) || $token[0] === T_WHITESPACE) {
                    continue;
                }
                if ($token[0] === T_STRING) {
                    $name         = strtolower($token[1]);
                    $next         = self::nextSignificant($tokens, $index);
                    $isCall       = $next === '(';
                    $isMethodCall = $isCall && in_array($previous, [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON], true);
                    $isFreeCall   = $isCall && !in_array($previous, [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW], true);
                    if ($isFreeCall && in_array($name, self::WEAK_RANDOM, true)) {
                        $violations[] = $file->getPathname() . ':' . $token[2] . ' ' . $name . '()';
                    }
                    if ($isMethodCall && in_array($name, self::ORM_WRITES, true)) {
                        $violations[] = $file->getPathname() . ':' . $token[2] . ' ->' . $name . '()';
                    }
                    if ($isFreeCall && $name === 'random_int') {
                        $randomInt[] = $file->getFilename();
                    }
                }
                $previous = $token[0];
            }
        }
        self::assertSame([], $violations);
        self::assertSame(['CsprngRandomSource.php'], $randomInt, 'random_int() lives in the CSPRNG source only');
    }

    /**
     * The next non-whitespace token as text.
     *
     * @param list<array{0: int, 1: string, 2: int}|string> $tokens
     */
    private static function nextSignificant(array $tokens, int $index): ?string
    {
        for ($i = $index + 1; isset($tokens[$i]); ++$i) {
            $token = $tokens[$i];
            if (is_array($token)) {
                if ($token[0] !== T_WHITESPACE) {
                    return $token[1];
                }

                continue;
            }

            return $token;
        }

        return null;
    }
}
