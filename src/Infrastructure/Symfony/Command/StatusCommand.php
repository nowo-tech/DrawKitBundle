<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Infrastructure\Symfony\Command;

use Nowo\DrawKitBundle\Application\DrawOperationsInterface;
use Nowo\DrawKitBundle\Domain\Exception\DrawKitException;
use Nowo\DrawKitBundle\Domain\Model\ActorRef;
use Nowo\DrawKitBundle\Domain\Model\DrawId;
use Nowo\DrawKitBundle\Domain\Model\ExchangeDate;
use Nowo\DrawKitBundle\Domain\Model\Money;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * `nowo:draw-kit:status <draw-id>`: the public state of a draw (no pairs) as the `system` actor; the host's checker or
 * an access listener must grant `DRAW_VIEW_STATUS` to `system` (deny by default). Exit 0, 1 on a refusal.
 */
#[AsCommand(name: 'nowo:draw-kit:status', description: 'Show the public state of a draw (version, counts, metadata; never the pairs)')]
final class StatusCommand extends Command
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
        $this->addArgument('draw-id', InputArgument::REQUIRED, 'The draw id (UUID)');
    }

    /**
     * {@inheritDoc}
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        try {
            $status = $this->operations->status(new DrawId(CommandSupport::argument($input, 'draw-id')), ActorRef::system());
        } catch (DrawKitException $e) {
            return $this->support->fail($io, $e);
        }
        $io->definitionList(
            ['Scope' => (string) $status->scope],
            ['Mode' => $status->mode->value],
            ['Version' => (string) $status->version],
            ['Participants' => (string) $status->participantCount],
            ['Revealed' => (string) $status->revealedCount],
            ['Inferable' => $status->inferable ? 'yes' : 'no'],
            ['Budget' => $status->budget instanceof Money ? $status->budget->minor . ' ' . $status->budget->currency : '-'],
            ['Exchange date' => $status->date instanceof ExchangeDate ? $status->date->value : '-'],
            ['Drawn at' => $status->drawnAt?->format('Y-m-d H:i:s') ?? '-'],
        );

        return Command::SUCCESS;
    }
}
