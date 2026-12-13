<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Infrastructure\Symfony\Command;

use Nowo\DrawKitBundle\Application\DrawOperationsInterface;
use Nowo\DrawKitBundle\Domain\Exception\DrawKitException;
use Nowo\DrawKitBundle\Domain\Model\ActorRef;
use Nowo\DrawKitBundle\Domain\Model\ParticipantRef;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

use function sprintf;

/**
 * `nowo:draw-kit:forget-participant <ref> --yes`: replaces the participant by a per-draw erased placeholder in every
 * version of every draw (GDPR erasure, Q-DK-11), as the `system` actor; audited. Without `--yes` nothing changes.
 */
#[AsCommand(name: 'nowo:draw-kit:forget-participant', description: 'Replace a participant by an erased placeholder in every draw (GDPR erasure)')]
final class ForgetParticipantCommand extends Command
{
    /**
     * Builds the command.
     */
    public function __construct(private readonly DrawOperationsInterface $operations, private readonly CommandSupport $support)
    {
        parent::__construct();
    }

    /**
     * {@inheritDoc}
     */
    protected function configure(): void
    {
        $this
            ->addArgument('participant', InputArgument::REQUIRED, 'The participant ref (as the host stored it)')
            ->addOption('yes', null, InputOption::VALUE_NONE, 'Confirm the erasure');
    }

    /**
     * {@inheritDoc}
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        if (!(bool) $input->getOption('yes')) {
            $io->warning('Nothing changed: add --yes to erase the participant from every draw.');

            return Command::INVALID;
        }
        try {
            $draws = $this->operations->forgetParticipant(new ParticipantRef(CommandSupport::argument($input, 'participant')), ActorRef::system());
        } catch (DrawKitException $e) {
            return $this->support->fail($io, $e);
        }
        $io->success(sprintf('%d draw(s) changed.', $draws));

        return Command::SUCCESS;
    }
}
