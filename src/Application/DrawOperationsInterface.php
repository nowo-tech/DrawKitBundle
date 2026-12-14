<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Application;

use DateTimeImmutable;
use Nowo\DrawKitBundle\Domain\Draw\Draw;
use Nowo\DrawKitBundle\Domain\Draw\DrawAssignmentList;
use Nowo\DrawKitBundle\Domain\Draw\DrawMode;
use Nowo\DrawKitBundle\Domain\Draw\DrawRequest;
use Nowo\DrawKitBundle\Domain\Draw\DrawResult;
use Nowo\DrawKitBundle\Domain\Draw\DrawStatus;
use Nowo\DrawKitBundle\Domain\Draw\ParticipantDataExport;
use Nowo\DrawKitBundle\Domain\Draw\RevealedAssignment;
use Nowo\DrawKitBundle\Domain\Exception\DrawKitException;
use Nowo\DrawKitBundle\Domain\Model\ActorRef;
use Nowo\DrawKitBundle\Domain\Model\DrawId;
use Nowo\DrawKitBundle\Domain\Model\DrawScope;
use Nowo\DrawKitBundle\Domain\Model\ExchangeDate;
use Nowo\DrawKitBundle\Domain\Model\Money;
use Nowo\DrawKitBundle\Domain\Model\ParticipantRef;

/**
 * The application operations of the bundle (contract section 7): the host exposes them on its own routes (0.1 ships
 * no controller). DDD hosts depend on this interface; standard hosts may use the service directly.
 */
interface DrawOperationsInterface
{
    /**
     * Creates the draw of the scope (one per scope by default) or updates its metadata (`$drawId` names one draw);
     * metadata changes never create a version. `$mode` null keeps the draw's mode (or `default_mode` on creation).
     *
     * @throws DrawKitException ACCESS_001 / ACCESS_002
     */
    public function configure(DrawScope $scope, ActorRef $actor, ?Money $budget = null, ?ExchangeDate $date = null, ?DrawMode $mode = null, ?DrawId $drawId = null): Draw;

    /**
     * Draws (first run) or redraws (confirmed, expected version) and persists the version whole in one write unit.
     *
     * @throws DrawKitException DRAW_001…006, DRAW_008, DRAW_009, ACCESS_001 / ACCESS_002
     */
    public function run(DrawRequest $request): DrawResult;

    /**
     * The actor's own recipient in the current version; sets `revealed_at` on the first call.
     *
     * @throws DrawKitException DRAW_007 (also for a non-participant), ACCESS_001 / ACCESS_002
     */
    public function revealOwn(DrawId $drawId, ActorRef $actor): RevealedAssignment;

    /**
     * The public state of the draw (no pairs).
     *
     * @throws DrawKitException ACCESS_001 / ACCESS_002
     */
    public function status(DrawId $drawId, ActorRef $actor): DrawStatus;

    /**
     * Every pair of the current version for an organizer, only with `security.organizer_can_view_all`; audited.
     *
     * @throws DrawKitException ACCESS_001 / ACCESS_002
     */
    public function viewAll(DrawId $drawId, ActorRef $actor): DrawAssignmentList;

    /**
     * Replaces the participant by a per-draw erased placeholder in every version of every draw (GDPR erasure, Q-DK-11);
     * returns the draws changed. For the host's eraser and the console: no access check.
     */
    public function forgetParticipant(ParticipantRef $participant, ActorRef $actor): int;

    /**
     * Replaces `$forgotten` by a per-draw erased placeholder in `created_by` and `drawn_by` of every draw (GDPR erasure of
     * an organizer, QDA-2); returns the draws changed. For the host's eraser and the console: no access check.
     */
    public function forgetActor(ActorRef $forgotten, ActorRef $actor): int;

    /**
     * Deletes every draw of a scope the host removed; returns the draws deleted. No access check.
     */
    public function forgetScope(DrawScope $scope, ActorRef $actor): int;

    /**
     * The person's data (GDPR export): the current draws they give in with their own recipient, and the draws created
     * or drawn by `$actor` (default: the actor with the participant's value, the identity mapping). No access check and
     * no `revealed_at` change: the host's export flow is the gate.
     */
    public function exportParticipantData(ParticipantRef $participant, ?ActorRef $actor = null): ParticipantDataExport;

    /**
     * Deletes the versions superseded more than `retention.superseded_days` ago; returns how many.
     */
    public function purge(ActorRef $actor, ?DateTimeImmutable $now = null): int;
}
