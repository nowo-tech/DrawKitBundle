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

use function is_string;
use function sprintf;

/**
 * `nowo:draw-kit:forget-participant <ref> --yes [--actor <actor-ref>]`: replaces the participant by a per-draw erased
 * placeholder in every version of every draw (GDPR erasure, Q-DK-11), then the same person's actor ref (`--actor`, by
 * default `<ref>`) in `created_by` / `drawn_by`, as the `system` actor; audited. Without `--yes` nothing changes.
 */
#[AsCommand(name: 'nowo:draw-kit:forget-participant', description: 'Replace a person by an erased placeholder in every draw, as participant and as organizer (GDPR erasure)')]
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
            ->addOption('actor', null, InputOption::VALUE_REQUIRED, 'The same person\'s actor ref when it differs from the participant ref (created_by / drawn_by)')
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
            $participant = new ParticipantRef(CommandSupport::argument($input, 'participant'));
            $actor       = $input->getOption('actor');
            $draws       = $this->operations->forgetParticipant($participant, ActorRef::system());
            $organized   = $this->operations->forgetActor(new ActorRef(is_string($actor) && $actor !== '' ? $actor : $participant->value), ActorRef::system());
        } catch (DrawKitException $e) {
            return $this->support->fail($io, $e);
        }
        $io->success(sprintf('%d draw(s) changed as participant, %d as organizer.', $draws, $organized));

        return Command::SUCCESS;
    }
}
