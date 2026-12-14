<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Infrastructure\Symfony\Command;

use Nowo\DrawKitBundle\Application\DrawOperationsInterface;
use Nowo\DrawKitBundle\Domain\Model\ActorRef;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

use function sprintf;

/**
 * `nowo:draw-kit:purge`: deletes the versions superseded more than `retention.superseded_days` ago (Q-DK-9) in
 * batches, as the `system` actor; audited. Schedule it daily (cron or Symfony Scheduler of the host).
 */
#[AsCommand(name: 'nowo:draw-kit:purge', description: 'Delete draw versions superseded longer ago than the retention window')]
final class PurgeCommand extends Command
{
    /**
     * Builds the command.
     */
    public function __construct(private readonly DrawOperationsInterface $operations)
    {
        parent::__construct();
    }

    /**
     * {@inheritDoc}
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $count = $this->operations->purge(ActorRef::system());
        (new SymfonyStyle($input, $output))->success(sprintf('%d superseded version(s) deleted.', $count));

        return Command::SUCCESS;
    }
}
