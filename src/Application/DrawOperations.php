<?php

declare(strict_types=1);

namespace Nowo\DrawKitBundle\Application;

use DateTimeImmutable;
use Nowo\DrawKitBundle\Domain\Audit\DrawAuditRecord;
use Nowo\DrawKitBundle\Domain\Draw\Assignment;
use Nowo\DrawKitBundle\Domain\Draw\Draw;
use Nowo\DrawKitBundle\Domain\Draw\DrawAction;
use Nowo\DrawKitBundle\Domain\Draw\DrawAssignmentList;
use Nowo\DrawKitBundle\Domain\Draw\DrawMode;
use Nowo\DrawKitBundle\Domain\Draw\DrawRequest;
use Nowo\DrawKitBundle\Domain\Draw\DrawResult;
use Nowo\DrawKitBundle\Domain\Draw\DrawStatus;
use Nowo\DrawKitBundle\Domain\Draw\DrawSubject;
use Nowo\DrawKitBundle\Domain\Draw\DrawVersion;
use Nowo\DrawKitBundle\Domain\Draw\DrawVersionStatus;
use Nowo\DrawKitBundle\Domain\Draw\OrganizedDrawData;
use Nowo\DrawKitBundle\Domain\Draw\ParticipantDataExport;
use Nowo\DrawKitBundle\Domain\Draw\ParticipantDrawData;
use Nowo\DrawKitBundle\Domain\Draw\RevealedAssignment;
use Nowo\DrawKitBundle\Domain\Draw\StoredAssignment;
use Nowo\DrawKitBundle\Domain\Event\AssignmentRevealedEvent;
use Nowo\DrawKitBundle\Domain\Event\DrawConfiguredEvent;
use Nowo\DrawKitBundle\Domain\Event\DrawParticipantForgottenEvent;
use Nowo\DrawKitBundle\Domain\Event\DrawPerformedEvent;
use Nowo\DrawKitBundle\Domain\Event\DrawRedoneEvent;
use Nowo\DrawKitBundle\Domain\Exception\AccessDeniedException;
use Nowo\DrawKitBundle\Domain\Exception\DrawNotFoundException;
use Nowo\DrawKitBundle\Domain\Exception\ExclusionsTooRestrictiveException;
use Nowo\DrawKitBundle\Domain\Exception\IdempotencyKeyReusedException;
use Nowo\DrawKitBundle\Domain\Exception\InfeasibleDrawException;
use Nowo\DrawKitBundle\Domain\Exception\InvalidParticipantsException;
use Nowo\DrawKitBundle\Domain\Exception\NoAssignmentException;
use Nowo\DrawKitBundle\Domain\Exception\NotEnoughParticipantsException;
use Nowo\DrawKitBundle\Domain\Exception\RedrawNotConfirmedException;
use Nowo\DrawKitBundle\Domain\Exception\StaleDrawVersionException;
use Nowo\DrawKitBundle\Domain\Model\ActorRef;
use Nowo\DrawKitBundle\Domain\Model\DrawId;
use Nowo\DrawKitBundle\Domain\Model\DrawScope;
use Nowo\DrawKitBundle\Domain\Model\ExchangeDate;
use Nowo\DrawKitBundle\Domain\Model\Money;
use Nowo\DrawKitBundle\Domain\Model\ParticipantRef;
use Nowo\DrawKitBundle\Domain\Port\AssignmentCipherInterface;
use Nowo\DrawKitBundle\Domain\Port\DrawAccessGateInterface;
use Nowo\DrawKitBundle\Domain\Port\DrawAuditSinkInterface;
use Nowo\DrawKitBundle\Domain\Port\DrawScopeResolverInterface;
use Nowo\DrawKitBundle\Domain\Port\DrawStoreInterface;
use Nowo\DrawKitBundle\Domain\Port\IdGeneratorInterface;
use Nowo\DrawKitBundle\Domain\Port\ParticipantDirectoryInterface;
use Nowo\DrawKitBundle\Domain\Port\WriteRunnerInterface;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use SensitiveParameter;

use function count;

/**
 * The bundle's operations (contract sections 7, 8, 12). Validation, the feasibility check and the sampling run
 * **outside** any transaction; the version is then persisted whole in one write unit that locks the draw row, checks
 * the idempotency key, the expected version and the redo confirmation, supersedes the previous version and makes the
 * new one current. Events and audit follow the commit and never carry a pair. Stateless (FrankenPHP worker safe):
 * nothing of a call is kept on the service.
 */
final readonly class DrawOperations implements DrawOperationsInterface
{
    /**
     * Builds the operations.
     */
    public function __construct(
        private DrawStoreInterface $store,
        private WriteRunnerInterface $writer,
        private AssignmentSampler $sampler,
        private DrawAccessGateInterface $gate,
        private ParticipantDirectoryInterface $directory,
        private DrawScopeResolverInterface $scopes,
        private DrawAuditSinkInterface $audit,
        private IdGeneratorInterface $ids,
        private ClockInterface $clock,
        private DrawKitSettings $settings,
        private ?AssignmentCipherInterface $cipher = null,
        private ?EventDispatcherInterface $events = null,
        private ?LoggerInterface $logger = null,
        #[SensitiveParameter]
        private string $digestSecret = '',
        private FeasibilityChecker $feasibility = new FeasibilityChecker(),
        private AssignmentVerifier $verifier = new AssignmentVerifier(),
        private ForcedPairDetector $forced = new ForcedPairDetector(),
    ) {
    }

    /**
     * {@inheritDoc}
     */
    public function configure(DrawScope $scope, ActorRef $actor, ?Money $budget = null, ?ExchangeDate $date = null, ?DrawMode $mode = null, ?DrawId $drawId = null): Draw
    {
        if (!$this->scopes->exists($scope)) {
            throw new DrawNotFoundException();
        }
        $existing = null;
        if ($drawId instanceof DrawId) {
            $existing = $this->store->find($drawId);
            if (!$existing instanceof Draw || !$existing->scope->equals($scope)) {
                throw new DrawNotFoundException();
            }
        } elseif ($this->settings->onePerScope) {
            $existing = $this->store->findByScope($scope)[0] ?? null;
        }
        if ($existing instanceof Draw) {
            return $this->update($existing, $actor, $budget, $date, $mode);
        }
        $this->guard(DrawAction::Configure, new DrawSubject($scope), $actor);
        $now  = $this->now();
        $draw = new Draw(new DrawId($this->ids->generate()), $scope, $mode ?? $this->settings->defaultMode, $budget, $date, 0, 1, $actor, $now, $now);
        if (!$this->writer->write(fn (): bool => $this->store->insert($draw, $this->settings->onePerScope))) {
            // Another request created the scope's draw first (unique key): configure that one.
            $winner = $this->store->findByScope($scope)[0] ?? null;
            if (!$winner instanceof Draw) {
                throw new DrawNotFoundException();
            }

            return $this->update($winner, $actor, $budget, $date, $mode);
        }
        // @igor-ignore - the write runner runs the closure after the commit (the host's, when nested); the queue drops it at kernel.reset.
        $this->writer->afterCommit(function () use ($draw, $scope, $actor): void {
            $this->events?->dispatch(new DrawConfiguredEvent($draw->id, $scope, true, $actor));
            $this->audit->record(new DrawAuditRecord('configure', $actor, $scope, $draw->id, ['created' => true, 'mode' => $draw->mode->value]));
        });

        return $draw;
    }

    /**
     * {@inheritDoc}
     */
    public function run(DrawRequest $request): DrawResult
    {
        $draw = $this->load($request->drawId);
        $redo = $request->expectedVersion > 0 || $draw->isDrawn();
        $this->guard($redo ? DrawAction::Redo : DrawAction::Run, $draw->subject(), $request->actor);

        $graph = $this->graph($draw, $request);
        $mode  = $draw->mode;
        if (!$this->feasibility->hasPerfectMatching($graph)) {
            throw new InfeasibleDrawException();
        }
        $sample = $this->sampler->sample($graph, $mode);
        $this->verifier->verify($graph, $mode, $sample->recipients);

        $number = $request->expectedVersion + 1;
        $rows   = [];
        foreach ($sample->recipients as $giver => $recipient) {
            $rows[] = [$graph->participants[$giver], $this->seal($draw->id, $number, $graph->participants[$giver], $graph->participants[$recipient])];
        }
        $now       = $this->now();
        $key       = $request->idempotencyKey?->value;
        $digestKey = Digests::key($this->digestSecret);
        // Inferable (QDA-1): two or three people, or exclusions that force a pair (every participant can deduce it).
        $inferable = $graph->size <= DrawResult::INFERABLE_MAX || $this->forced->hasForcedPair($graph, $mode, $this->settings->exactCycleMaxParticipants);
        $version   = new DrawVersion($draw->id, $number, $graph->size, $graph->participantsDigest($digestKey), $graph->exclusionsDigest($digestKey), $mode, $sample->algorithm, $sample->attempts, $inferable, DrawVersionStatus::Current, $request->actor, $now, null, $key);

        // @igor-ignore - the write runner calls the closure inside one write unit and keeps nothing.
        $replayed = $this->writer->write(function () use ($request, $version, $rows, $key): ?DrawVersion {
            $locked = $this->store->lock($request->drawId);
            if (!$locked instanceof Draw) {
                throw new DrawNotFoundException();
            }
            if ($key !== null) {
                $previous = $this->store->findVersionByIdempotencyKey($locked->id, $key);
                if ($previous instanceof DrawVersion) {
                    if ($previous->participantsDigest !== $version->participantsDigest || $previous->exclusionsDigest !== $version->exclusionsDigest) {
                        throw new IdempotencyKeyReusedException();
                    }

                    return $previous;
                }
            }
            if ($locked->currentVersion !== $request->expectedVersion) {
                throw new StaleDrawVersionException();
            }
            if ($locked->isDrawn() && !$request->confirmRedraw) {
                throw new RedrawNotConfirmedException();
            }
            $this->store->storeVersion($version, $rows);

            return null;
        });
        if ($replayed instanceof DrawVersion) {
            return new DrawResult($replayed->number, $replayed->participantCount, $replayed->isInferable(), $replayed->algorithm, $replayed->attempts, true);
        }

        $context = ['version' => $number, 'participants' => $graph->size, 'exclusions' => count($request->exclusions), 'algorithm' => $sample->algorithm->value, 'attempts' => $sample->attempts, 'inferable' => $inferable, 'participants_digest' => $version->participantsDigest];
        // @igor-ignore - the write runner runs the closure after the commit (the host's, when nested); the queue drops it at kernel.reset.
        $this->writer->afterCommit(function () use ($draw, $request, $number, $graph, $sample, $context): void {
            if ($number > 1) {
                $this->events?->dispatch(new DrawRedoneEvent($draw->id, $draw->scope, $number, $number - 1, $graph->size, $sample->algorithm, $request->actor));
                $this->audit->record(new DrawAuditRecord('redo', $request->actor, $draw->scope, $draw->id, $context + ['superseded_version' => $number - 1]));
            } else {
                $this->events?->dispatch(new DrawPerformedEvent($draw->id, $draw->scope, $number, $graph->size, $sample->algorithm, $request->actor));
                $this->audit->record(new DrawAuditRecord('run', $request->actor, $draw->scope, $draw->id, $context));
            }
        });

        return new DrawResult($number, $graph->size, $inferable, $sample->algorithm, $sample->attempts);
    }

    /**
     * {@inheritDoc}
     */
    public function revealOwn(DrawId $drawId, ActorRef $actor): RevealedAssignment
    {
        $draw = $this->load($drawId);
        $this->guard(DrawAction::Reveal, $draw->subject(), $actor);
        $participant = $this->directory->participantFor($draw->scope, $actor);
        if (!$participant instanceof ParticipantRef) {
            throw new NoAssignmentException();
        }
        $now = $this->now();
        /** @var array{0: StoredAssignment, 1: bool} $found */
        // @igor-ignore - the write runner calls the closure inside one write unit and keeps nothing.
        $found = $this->writer->write(function () use ($drawId, $participant, $now): array {
            $locked = $this->store->lock($drawId);
            $row    = $locked instanceof Draw && $locked->isDrawn() ? $this->store->findAssignment($drawId, $locked->currentVersion, $participant) : null;
            if (!$row instanceof StoredAssignment) {
                throw new NoAssignmentException();
            }

            return [$row, $this->store->markRevealed($drawId, $row->version, $participant, $now)];
        });
        [$row, $first] = $found;
        $recipient     = $this->open($row);
        // @igor-ignore - the write runner runs the closure after the commit (the host's, when nested); the queue drops it at kernel.reset.
        $this->writer->afterCommit(function () use ($drawId, $row, $participant, $first): void {
            $this->events?->dispatch(new AssignmentRevealedEvent($drawId, $row->version, $participant, $first));
            if ($this->settings->logReveals) {
                $this->logger?->info('Draw {draw_id} version {version}: an assignment was revealed (first: {first}).', ['draw_id' => $drawId->value, 'version' => $row->version, 'first' => $first]);
            }
        });

        return new RevealedAssignment($row->version, $recipient, $first);
    }

    /**
     * {@inheritDoc}
     */
    public function status(DrawId $drawId, ActorRef $actor): DrawStatus
    {
        $draw = $this->load($drawId);
        $this->guard(DrawAction::ViewStatus, $draw->subject(), $actor);
        $version     = $draw->isDrawn() ? $this->store->findVersion($drawId, $draw->currentVersion) : null;
        $participant = $this->directory->participantFor($draw->scope, $actor);
        $own         = $version instanceof DrawVersion && $participant instanceof ParticipantRef ? $this->store->findAssignment($drawId, $version->number, $participant) : null;

        return new DrawStatus(
            $draw->id,
            $draw->scope,
            $draw->mode,
            $draw->currentVersion,
            $version instanceof DrawVersion ? $version->participantCount : 0,
            $draw->budget,
            $draw->date,
            $version?->drawnAt,
            $version instanceof DrawVersion && $version->isInferable(),
            $own instanceof StoredAssignment,
            $own?->revealedAt instanceof DateTimeImmutable,
            $version instanceof DrawVersion ? $this->store->countRevealed($drawId, $version->number) : 0,
        );
    }

    /**
     * {@inheritDoc}
     */
    public function viewAll(DrawId $drawId, ActorRef $actor): DrawAssignmentList
    {
        $draw = $this->load($drawId);
        if (!$this->settings->organizerCanViewAll) {
            throw new AccessDeniedException();
        }
        $this->guard(DrawAction::ViewAll, $draw->subject(), $actor);
        $assignments = [];
        foreach ($draw->isDrawn() ? $this->store->assignments($drawId, $draw->currentVersion) : [] as $row) {
            $assignments[] = new Assignment($row->giver, $this->open($row));
        }
        // Recorded at once, even inside a host transaction that may roll back: the pairs were shown.
        $this->audit->record(new DrawAuditRecord('view_all', $actor, $draw->scope, $drawId, ['version' => $draw->currentVersion, 'assignments' => count($assignments)]));

        return new DrawAssignmentList($draw->currentVersion, $assignments);
    }

    /**
     * {@inheritDoc}
     */
    public function forgetParticipant(ParticipantRef $participant, ActorRef $actor): int
    {
        $digestKey = Digests::key($this->digestSecret);
        $draws     = 0;
        $total     = 0;
        foreach ($this->store->drawsWithGiver($participant) as $drawId) {
            // @igor-ignore - the write runner calls the closure inside one write unit and keeps nothing.
            $rows = $this->writer->write(function () use ($drawId, $participant, $digestKey): int {
                if (!$this->store->lock($drawId) instanceof Draw) {
                    return 0;
                }
                $placeholder = new ParticipantRef('erased:' . $this->ids->generate());
                $changed     = 0;
                /** @var array<int, list<ParticipantRef>> $givers the givers of every version after the erasure */
                $givers = [];
                foreach ($this->store->assignments($drawId) as $row) {
                    $recipient    = $this->open($row);
                    $giver        = $row->giver->equals($participant) ? $placeholder : $row->giver;
                    $newRecipient = $recipient->equals($participant) ? $placeholder : $recipient;
                    if ($giver !== $row->giver || $newRecipient !== $recipient) {
                        $this->store->rewriteAssignment($row, $giver, $this->seal($drawId, $row->version, $giver, $newRecipient));
                        ++$changed;
                    }
                    $givers[$row->version][] = $giver;
                }
                if ($changed > 0) {
                    // The stored digests named the erased person (QDA-2): the participants one is recomputed with the
                    // placeholder; the exclusions one cannot be (the exclusions are not stored) and is cleared.
                    foreach ($givers as $version => $refs) {
                        $this->store->rewriteVersionDigests($drawId, $version, Digests::participants($refs, $digestKey), null);
                    }
                }
                $this->store->replaceActor($drawId, $participant->value, $placeholder->value);

                return $changed;
            });
            if ($rows > 0) {
                ++$draws;
                $total += $rows;
                // @igor-ignore - the write runner runs the closure after the commit (the host's, when nested); the queue drops it at kernel.reset.
                $this->writer->afterCommit(function () use ($drawId, $rows): void {
                    $this->events?->dispatch(new DrawParticipantForgottenEvent($drawId, $rows));
                });
            }
        }
        $this->writer->afterCommit(fn () => $this->audit->record(new DrawAuditRecord('forget', $actor, null, null, ['draws' => $draws, 'rows' => $total])));

        return $draws;
    }

    /**
     * {@inheritDoc}
     */
    public function forgetActor(ActorRef $forgotten, ActorRef $actor): int
    {
        $draws = 0;
        foreach ($this->store->drawsWithActor($forgotten->value) as $drawId) {
            // @igor-ignore - the write runner calls the closure inside one write unit and keeps nothing.
            $changed = $this->writer->write(function () use ($drawId, $forgotten): int {
                if (!$this->store->lock($drawId) instanceof Draw) {
                    return 0;
                }

                return $this->store->replaceActor($drawId, $forgotten->value, 'erased:' . $this->ids->generate());
            });
            $draws += $changed > 0 ? 1 : 0;
        }
        $this->writer->afterCommit(fn () => $this->audit->record(new DrawAuditRecord('forget_actor', $actor, null, null, ['draws' => $draws])));

        return $draws;
    }

    /**
     * {@inheritDoc}
     */
    public function forgetScope(DrawScope $scope, ActorRef $actor): int
    {
        $deleted = $this->writer->write(fn (): int => $this->store->deleteScope($scope));
        $this->writer->afterCommit(fn () => $this->audit->record(new DrawAuditRecord('forget_scope', $actor, $scope, null, ['draws' => $deleted])));

        return $deleted;
    }

    /**
     * {@inheritDoc}
     */
    public function exportParticipantData(ParticipantRef $participant, ?ActorRef $actor = null): ParticipantDataExport
    {
        $assignments = [];
        foreach ($this->store->currentAssignmentsOf($participant) as [$draw, $row]) {
            $assignments[] = new ParticipantDrawData($draw->id, $draw->scope, $row->version, $this->open($row), $row->revealedAt);
        }
        $actor ??= new ActorRef($participant->value);
        $organized = [];
        foreach ($this->store->drawsWithActor($actor->value) as $drawId) {
            $draw = $this->store->find($drawId);
            if (!$draw instanceof Draw) {
                continue;
            }
            $drawn = [];
            foreach ($this->store->versions($drawId) as $version) {
                if ($version->drawnBy->equals($actor)) {
                    $drawn[] = $version->number;
                }
            }
            $created = $draw->createdBy->equals($actor);
            if ($created || $drawn !== []) {
                $organized[] = new OrganizedDrawData($drawId, $draw->scope, $created, $draw->createdAt, $drawn);
            }
        }

        return new ParticipantDataExport($assignments, $organized);
    }

    /**
     * {@inheritDoc}
     */
    public function purge(ActorRef $actor, ?DateTimeImmutable $now = null): int
    {
        $before = ($now ?? $this->now())->modify('-' . $this->settings->supersededDays . ' days');
        $purged = 0;
        do {
            $batch = $this->writer->write(fn (): int => $this->store->purgeSuperseded($before, $this->settings->purgeBatch));
            $purged += $batch;
        } while ($batch === $this->settings->purgeBatch);
        $this->writer->afterCommit(fn () => $this->audit->record(new DrawAuditRecord('purge', $actor, null, null, ['versions' => $purged, 'days' => $this->settings->supersededDays])));

        return $purged;
    }

    /**
     * Metadata update of an existing draw under its row lock.
     */
    private function update(Draw $draw, ActorRef $actor, ?Money $budget, ?ExchangeDate $date, ?DrawMode $mode): Draw
    {
        $this->guard(DrawAction::Configure, $draw->subject(), $actor);
        $now = $this->now();
        // @igor-ignore - the write runner calls the closure inside one write unit and keeps nothing.
        $updated = $this->writer->write(function () use ($draw, $budget, $date, $mode, $now): Draw {
            $locked = $this->store->lock($draw->id);
            if (!$locked instanceof Draw) {
                throw new DrawNotFoundException();
            }
            $updated = $locked->withMetadata($mode ?? $locked->mode, $budget, $date, $now);
            $this->store->updateMetadata($updated);

            return $updated;
        });
        // @igor-ignore - the write runner runs the closure after the commit (the host's, when nested); the queue drops it at kernel.reset.
        $this->writer->afterCommit(function () use ($updated, $actor): void {
            $this->events?->dispatch(new DrawConfiguredEvent($updated->id, $updated->scope, false, $actor));
            $this->audit->record(new DrawAuditRecord('configure', $actor, $updated->scope, $updated->id, ['created' => false, 'mode' => $updated->mode->value]));
        });

        return $updated;
    }

    /**
     * The participant graph of a run, after the size, exclusion, option and membership rules (DRAW_001 / DRAW_002 /
     * DRAW_009).
     *
     * @throws NotEnoughParticipantsException
     * @throws InvalidParticipantsException
     * @throws ExclusionsTooRestrictiveException
     */
    private function graph(Draw $draw, DrawRequest $request): ParticipantGraph
    {
        $n = count($request->participants);
        if ($n < $this->settings->minParticipants || $n > $this->settings->maxParticipants) {
            throw new NotEnoughParticipantsException();
        }
        if (count($request->exclusions) > $this->settings->maxExclusionsPerParticipant * $n) {
            throw new InvalidParticipantsException('Too many exclusions.');
        }
        $graph = ParticipantGraph::build($request->participants, $request->exclusions);
        // QDA-1 / QDA-8: a giver with one possible recipient (or a recipient with one possible giver) is a forced pair
        // everybody can deduce; refused early, before any matching or random draw.
        if ($n >= 3 && $graph->minimumOptions() < 2) {
            throw new ExclusionsTooRestrictiveException();
        }
        foreach ($graph->participants as $participant) {
            if (!$this->directory->isMember($draw->scope, $participant)) {
                throw new InvalidParticipantsException('A participant is not a member of the scope.');
            }
        }

        return $graph;
    }

    /**
     * The draw or ACCESS_001.
     *
     * @throws DrawNotFoundException
     */
    private function load(DrawId $id): Draw
    {
        return $this->store->find($id) ?? throw new DrawNotFoundException();
    }

    /**
     * Asks the gate; ACCESS_002 when refused.
     *
     * @throws AccessDeniedException
     */
    private function guard(DrawAction $action, DrawSubject $subject, ActorRef $actor): void
    {
        if (!$this->gate->isGranted($action, $subject, $actor)) {
            throw new AccessDeniedException();
        }
    }

    /**
     * The stored form of a recipient (sealed when a cipher is configured).
     */
    private function seal(DrawId $drawId, int $version, ParticipantRef $giver, ParticipantRef $recipient): string
    {
        return $this->cipher?->seal($recipient, self::context($drawId, $version, $giver)) ?? $recipient->value;
    }

    /**
     * The recipient of a stored row.
     */
    private function open(StoredAssignment $row): ParticipantRef
    {
        return $this->cipher?->open($row->storedRecipient, self::context($row->drawId, $row->version, $row->giver)) ?? new ParticipantRef($row->storedRecipient);
    }

    /**
     * The associated data of a sealed recipient: `draw|version|giver`.
     */
    private static function context(DrawId $drawId, int $version, ParticipantRef $giver): string
    {
        return $drawId->value . '|' . $version . '|' . $giver->value;
    }

    /**
     * Now, second precision.
     */
    private function now(): DateTimeImmutable
    {
        $instant = $this->clock->now();

        return new DateTimeImmutable($instant->format('Y-m-d H:i:s'), $instant->getTimezone());
    }
}
