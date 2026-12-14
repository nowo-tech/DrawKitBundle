# Usage

## Table of contents

- [Concepts](#concepts)
- [Standard Symfony host](#standard-symfony-host)
- [DDD / hexagonal host](#ddd--hexagonal-host)
- [Operations](#operations)
- [Access](#access)
- [HTTP mapping](#http-mapping)
- [Errors](#errors)
- [Events and audit](#events-and-audit)
- [Console](#console)
- [Testing your integration](#testing-your-integration)

## Concepts

| Term | Meaning |
| --- | --- |
| Scope | `DrawScope(kind, id)`: what the draw belongs to in your application (first consumer app: `plan:<uuid>`). One draw per scope by default |
| Participant | `ParticipantRef`: an opaque reference of your application (user id, membership id), 1–128 bytes, compared byte for byte. The bundle never sees names |
| Actor | `ActorRef`: who calls the operation (`system` is reserved for the console) |
| Version | Each run stores a complete version; a redo supersedes it. Only the current version can be revealed |
| Mode | `derangement` (default; any valid assignment) or `single_cycle` (one loop through everybody) |
| Exclusion | `giver` may not give to `forbiddenRecipient`; `ExclusionSet::symmetric(a, b)` adds both directions |

## Standard Symfony host

Inject `DrawOperationsInterface` in your controller, build the value objects from your request, map the exceptions:

```php
use Nowo\DrawKitBundle\Application\DrawOperationsInterface;
use Nowo\DrawKitBundle\Domain\Draw\DrawRequest;
use Nowo\DrawKitBundle\Domain\Draw\ExclusionSet;
use Nowo\DrawKitBundle\Domain\Exception\DrawKitException;
use Nowo\DrawKitBundle\Domain\Model\{ActorRef, DrawScope, ExchangeDate, Money, ParticipantRef};

#[Route('/groups/{groupId}/draw', methods: ['PUT'])]
public function draw(string $groupId, Request $request, DrawOperationsInterface $draws): JsonResponse
{
    $actor = new ActorRef($this->getUser()->getUserIdentifier());
    try {
        $draw = $draws->configure(new DrawScope('group', $groupId), $actor, new Money($budgetMinor, 'EUR'), new ExchangeDate($date));
        $result = $draws->run(new DrawRequest(
            $draw->id,
            array_map(static fn (string $id): ParticipantRef => new ParticipantRef($id), $participantIds),
            $actor,
            expectedVersion: $expectedVersionFromIfMatch,
            confirmRedraw: $confirmRedraw,
        ));
    } catch (DrawKitException $e) {
        return new JsonResponse(['code' => $e->errorCode(), 'message' => $translator->trans($e->messageKey(), [], 'NowoDrawKitBundle')], $e->httpStatus());
    }

    return new JsonResponse(['version' => $result->version, 'participantCount' => $result->participantCount, 'inferable' => $result->inferable], 200, ['ETag' => $result->etag($draw->id->value)]);
}
```

Implement an access checker (below) and, when participant refs differ from user identifiers, a participant
directory.

## DDD / hexagonal host

Depend on `DrawOperationsInterface` and the ports only (`Nowo\DrawKitBundle\Domain\Port\*`); all of them are free of
Symfony, Doctrine and HTTP types. Plug your adapters by service id:

| Port | Purpose | Default |
| --- | --- | --- |
| `ParticipantDirectoryInterface` | `participantFor(scope, actor)` (the actor's participant ref or null), `isMember(scope, participant)` | Identity (`system` → null), everybody is a member |
| `DrawScopeResolverInterface` | `exists(scope)` | Every well-formed scope |
| `DrawKitAccessCheckerInterface` | Access (below) | Deny everything |
| `AssignmentCipherInterface` | `seal(recipient, context)` / `open(sealed, context)`; context `draw-id|version|giver` | None (plain refs) |
| `DrawAuditSinkInterface` | `record(DrawAuditRecord)` | PSR-3, or AuditKit |
| `RandomSourceInterface` | Tests only | `random_int()` |

Use `doctrine.entity_manager` for a dedicated connection and `doctrine.mapping: xml` (default) to keep attributes out
of your mapping directories.

## Operations

| Operation | Access | Returns | Notes |
| --- | --- | --- | --- |
| `configure(scope, actor, ?budget, ?date, ?mode, ?drawId)` | `DRAW_CONFIGURE` | `Draw` | Creates the scope's draw or updates its metadata (no new version). A concurrent creation ends with one draw |
| `run(DrawRequest)` | `DRAW_RUN` (first) / `DRAW_REDO` | `DrawResult` | Validates, checks feasibility, samples outside the transaction, stores the version under the row lock. Redo needs `expectedVersion` = current and `confirmRedraw` |
| `revealOwn(drawId, actor)` | `DRAW_REVEAL` + actor is a giver of the current version | `RevealedAssignment` | Marks `revealed_at` once (`firstReveal`); a non-participant gets `DRAW_007`, like "nothing drawn" |
| `status(drawId, actor)` | `DRAW_VIEW_STATUS` | `DrawStatus` | Version, counts (`revealedCount`), budget, date, drawn at, `inferable`, `actorIsParticipant`, `actorHasRevealed`; no pair |
| `viewAll(drawId, actor)` | `organizer_can_view_all` + `DRAW_VIEW_ALL` | `DrawAssignmentList` | Every view audited |
| `forgetParticipant(ref, actor)` | none (host eraser / console) | draws changed | `erased:<uuid>` placeholder per draw, in every version and in `created_by` / `drawn_by` |
| `forgetActor(forgotten, actor)` | none (host eraser / console `--actor`) | draws changed | `erased:<uuid>` in `created_by` / `drawn_by` of every draw (an organizer who is not a participant) |
| `forgetScope(scope, actor)` | none | draws deleted | When the host deletes the scope |
| `exportParticipantData(ref, ?actor)` | none | `ParticipantDataExport` | `assignments`: the subject's own current assignments as giver; `organized`: draws they created or drew. Bypasses the reveal gate and does not set `revealed_at` ([PRIVACY.md](PRIVACY.md#export)) |
| `purge(actor, ?now)` | none | versions deleted | Superseded versions older than `retention.superseded_days` |

`DrawRequest` arguments: `drawId`, `participants` (iterable of `ParticipantRef`, input order irrelevant),
`actor`, `expectedVersion = 0`, `confirmRedraw = false`, `exclusions = ExclusionSet::none()`, `?IdempotencyKey`.
The same idempotency key with the same participants and exclusions returns the stored result (`replayed: true`);
with others, `DRAW_008`.

`DrawResult::inferable` is true for 3 or fewer participants, when only one valid assignment exists, or when the
exclusions force a pair (a giver who can only end up with one recipient): warn the organizer that participants can
deduce part or all of the draw. It is stored on the version, so `status()` and replays return it too. When n ≥ 3,
exclusions that leave a participant fewer than two possible recipients or givers are refused (`DRAW_009`).
Exclusions are trusted organizer input ([SECURITY.md](SECURITY.md#exclusions-are-an-organizer-trust-boundary)).

## Access

```php
final readonly class PlanDrawAccessChecker implements DrawKitAccessCheckerInterface
{
    public function can(?object $user, DrawAction $action, DrawSubject $subject): bool
    {
        // $subject->scope is the plan, $subject->drawId the draw (null when creating)
        return match ($action) {
            DrawAction::Configure, DrawAction::Run, DrawAction::Redo => $this->plans->isOrganizer($user, $subject->scope->id),
            DrawAction::Reveal, DrawAction::ViewStatus => $this->plans->isMember($user, $subject->scope->id),
            DrawAction::ViewAll => false,
        };
    }

    public function canForActor(ActorRef $actor, DrawAction $action, DrawSubject $subject): bool
    {
        return $actor->isSystem() && $action === DrawAction::ViewStatus;   // console
    }

    public function actorFor(?object $user): ?ActorRef
    {
        return $user instanceof UserInterface ? new ActorRef($user->getUserIdentifier()) : null;
    }
}
```

- With a logged-in user (SecurityBundle token) the guard asks `can()`; without one, `canForActor()`.
- Listeners of `nowo_draw_kit.access_check` (`DrawAccessCheckEvent`) may `grant()` or `deny()`; a deny always wins.
- In Twig or controllers: `is_granted('DRAW_REVEAL', draw.subject())` through `DrawKitVoter`.
- `DRAW_VIEW_ALL` is refused before the checker is asked unless `security.organizer_can_view_all: true`.
- The bundle checks "actor is a giver of the current version" itself after a granted reveal; a checker cannot widen it.
- With a logged-in user, the actor passed to an operation must be the checker's `actorFor(user)`; otherwise the guard
  denies (`ACCESS_002`), so a controller cannot act as another user by mistake.

## HTTP mapping

| Host route (example) | Operation | Notes |
| --- | --- | --- |
| `PUT /groups/{id}/draw` | `configure` + `run` | `If-Match: "draw-<id>-v<n>"` → `expectedVersion`; answer with `ETag` from `DrawResult::etag()`; CSRF for session-authenticated forms |
| `GET /groups/{id}/draw` | `status` | No pair; cacheable per user only |
| `GET /groups/{id}/draw/me` | `revealOwn` | `Cache-Control: no-store, private`; never inside a bulk payload; resolve the display name host-side |

Prefer a POST (with CSRF) for the reveal when `revealed_at` matters to you: the first call marks it.

## Errors

| Code | Exception | HTTP | When |
| --- | --- | --- | --- |
| `DRAW_000` | `InvalidValueException` | 422 | A value object refused its input |
| `DRAW_001` | `NotEnoughParticipantsException` | 422 | Fewer than `min_participants` or more than `max_participants` |
| `DRAW_002` | `InvalidParticipantsException` | 422 | Duplicates, unknown or self exclusions, too many exclusions, a non-member |
| `DRAW_003` | `InfeasibleDrawException` | 422 | No valid assignment exists |
| `DRAW_004` | `DrawTooConstrainedException` | 422 | Attempts exhausted above the exact sampler cap |
| `DRAW_005` | `RedrawNotConfirmedException` | 409 | A version exists and `confirmRedraw` is false |
| `DRAW_006` | `StaleDrawVersionException` | 412 | `expectedVersion` is not the current version |
| `DRAW_007` | `NoAssignmentException` | 404 | Nothing to reveal for this actor |
| `DRAW_008` | `IdempotencyKeyReusedException` | 409 | Key reused with other participants or exclusions |
| `DRAW_009` | `ExclusionsTooRestrictiveException` | 422 | n ≥ 3 and a participant keeps fewer than two possible recipients or givers |
| `ACCESS_001` | `DrawNotFoundException` | 404 | Unknown draw or scope |
| `ACCESS_002` | `AccessDeniedException` | 403 | Refused by the guard |
| `CONFLICT_001` / `002` | transaction-doctrine | 409 | Lock conflict after the replays |

`errorCode()`, `httpStatus()` and `messageKey()` (`draw_kit.error.<code>`, domain `NowoDrawKitBundle`) are on every
`DrawKitException`. Messages never contain a ref, a name or a pair.

## Events and audit

| Event | Payload |
| --- | --- |
| `DrawConfiguredEvent` | draw id, scope, created flag, actor |
| `DrawPerformedEvent` | draw id, scope, version, participant count, algorithm, actor |
| `DrawRedoneEvent` | as above + superseded version |
| `AssignmentRevealedEvent` | draw id, version, **giver** ref, first reveal |
| `DrawParticipantForgottenEvent` | draw id, rows changed |

Dispatched after the commit: inside a host transaction, after the host's outermost commit, never inside it, so a
listener may write on the same connection ([CONCURRENCY.md](CONCURRENCY.md#host-transactions)); a host rollback drops
them. Send "the draw is ready" notifications from `DrawPerformedEvent`. Audit actions: `configure`, `run`, `redo`,
`view_all`, `forget`, `forget_actor`, `forget_scope`, `purge` (context: ids, counts, digests, `inferable`).

## Console

| Command | Exit codes | Notes |
| --- | --- | --- |
| `nowo:draw-kit:status <draw-id>` | 0, 1 | As the `system` actor through `canForActor()`; prints no pair |
| `nowo:draw-kit:forget-participant <ref> --yes [--actor <actor-ref>]` | 0, 1, 2 (no `--yes`) | Erasure in every draw; `--actor` also erases that organizer ref (defaults to `<ref>`) |
| `nowo:draw-kit:purge` | 0 | Schedule it daily (cron / Scheduler) |

## Testing your integration

`Nowo\DrawKitBundle\Testing\SeededRandomSource` gives reproducible draws in host tests:

```yaml
# config/packages/test/nowo_draw_kit.yaml
nowo_draw_kit:
    random_source: app.seeded_draws   # service: Nowo\DrawKitBundle\Testing\SeededRandomSource, arguments: [42]
```

The container refuses `random_source` in any other environment.
