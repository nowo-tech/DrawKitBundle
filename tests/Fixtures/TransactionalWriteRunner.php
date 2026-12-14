<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Tests\Fixtures;

use Doctrine\DBAL\Connection;
use Nowo\DrawKitBundle\Domain\Port\WriteRunnerInterface;

/**
 * One plain DBAL transaction per unit (no replay): the application tests' write runner.
 */
final readonly class TransactionalWriteRunner implements WriteRunnerInterface
{
    public function __construct(private Connection $connection)
    {
    }

    public function write(callable $work): mixed
    {
        return $this->connection->transactional(static fn (): mixed => $work());
    }

    public function afterCommit(callable $work): void
    {
        $work();
    }
}
