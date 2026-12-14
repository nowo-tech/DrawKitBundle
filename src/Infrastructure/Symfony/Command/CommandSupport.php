<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Infrastructure\Symfony\Command;

use Nowo\DrawKitBundle\Domain\Exception\DrawKitException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\Translation\TranslatorInterface;

use function is_string;
use function sprintf;

/**
 * Shared console helpers: a bundle failure is printed as its code and its static (translated) message, never a ref.
 */
final readonly class CommandSupport
{
    /** Translation domain of the error messages (NowoDrawKitBundle::TRANSLATION_DOMAIN). */
    public const TRANSLATION_DOMAIN = 'NowoDrawKitBundle';

    /**
     * Builds the helper.
     */
    public function __construct(private ?TranslatorInterface $translator = null)
    {
    }

    /**
     * A string argument ('' when absent; the value object then refuses it).
     */
    public static function argument(InputInterface $input, string $name): string
    {
        $value = $input->getArgument($name);

        return is_string($value) ? $value : '';
    }

    /**
     * Prints the failure and returns the failure exit code.
     */
    public function fail(SymfonyStyle $io, DrawKitException $e): int
    {
        $message = $this->translator?->trans($e->messageKey(), [], self::TRANSLATION_DOMAIN) ?? $e->getMessage();
        $io->error(sprintf('[%s] %s', $e->errorCode(), $message));

        return Command::FAILURE;
    }
}
