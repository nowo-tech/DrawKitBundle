<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Domain\Audit;

use Nowo\DrawKitBundle\Domain\Model\ActorRef;
use Nowo\DrawKitBundle\Domain\Model\DrawId;
use Nowo\DrawKitBundle\Domain\Model\DrawScope;

/**
 * One audit entry (contract section 10): `configure`, `run`, `redo`, `view_all`, `forget`, `forget_actor`, `forget_scope` or `purge`
 * with ids, versions, counts and digests. **Never** a recipient, a pair, a name or the exclusion list.
 */
final readonly class DrawAuditRecord
{
    /**
     * @param array<string, bool|int|string|null> $context flat, ids / counts / digests only
     */
    public function __construct(
        public string $action,
        public ActorRef $actor,
        public ?DrawScope $scope = null,
        public ?DrawId $drawId = null,
        public array $context = [],
    ) {
    }

    /**
     * The flat context of a log record or an action-log row.
     *
     * @return array<string, bool|int|string|null>
     */
    public function toArray(): array
    {
        return [
            'action'     => $this->action,
            'actor'      => $this->actor->value,
            'scope_kind' => $this->scope?->kind,
            'scope_id'   => $this->scope?->id,
            'draw_id'    => $this->drawId?->value,
        ] + $this->context;
    }
}
