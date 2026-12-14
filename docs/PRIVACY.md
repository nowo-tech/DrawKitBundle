# Privacy

## Table of contents

- [Personal data](#personal-data)
- [Minimisation](#minimisation)
- [Export](#export)
- [Erasure](#erasure)
- [Retention](#retention)

## Personal data

The bundle stores pseudonymous references of the host (participant refs, actor refs) and the link giver → recipient
per version, plus `revealed_at`. It never stores names, e-mails or the exclusion list.

## Minimisation

- Exclusions are kept only as an HMAC-SHA-256 digest keyed from `kernel.secret` (contract Q-DK-9, QDA-3); the host
  keeps them if it wants to reuse them. The participants digest is keyed the same way.
- Events, audit and logs carry ids, versions, counts and digests, never a pair.
- The organizer sees a reveal count, not who has revealed (Q-DK-6).
- Optional `AssignmentCipherInterface` seals each stored recipient.

## Export

`exportParticipantData(ParticipantRef $participant, ?ActorRef $actor = null)` returns a `ParticipantDataExport`:

- `assignments`: for each draw where the subject is a giver of the current version: draw id, scope, version, the
  subject's own recipient and `revealed_at`. It never returns who gives to the subject (that is the other
  participant's data).
- `organized`: each draw the subject created or drew as organizer (`created_by` / `drawn_by` equal to the actor,
  which defaults to the participant ref): draw id, scope, whether they created it, when, and the versions they drew.

The export is an access-right answer (GDPR art. 15), not a reveal: it **does not go through the reveal gate** and does
**not** set `revealed_at`, so an export may show a recipient the subject has not revealed yet. Hosts that keep the
surprise should export only after the exchange date, or tell the subject. Rows are matched byte for byte in PHP. A
UserKit-style export bridge is planned for 0.2.

## Erasure

`forgetParticipant(ParticipantRef)` (or `nowo:draw-kit:forget-participant <ref> --yes`) replaces the ref, in every
version of every draw, with one placeholder per draw `erased:<uuid v7>` (same placeholder as giver and as recipient, so
the bijection stays checkable), and in `created_by` / `drawn_by`. The draw stays valid; the giver who drew the erased
person reveals the placeholder, which the host renders as "an erased participant" (Q-DK-11); the organizer may redo.
Each version's participants digest is recomputed with the placeholder and its exclusions digest is cleared (`NULL`), so
no stored value is derived from the erased ref.

`forgetActor(ActorRef $forgotten, ActorRef $actor)` (or the command's `--actor <ref>`) replaces an organizer's actor
ref in `created_by` of every draw and `drawn_by` of every version, for people who organized draws without being a
participant. Both are audited (`forget`, `forget_actor`) without the ref.

**Erasure and later runs.** Erasure rewrites what is stored. A later `run()` stores the refs the host passes: if the
host still lists the erased person, they are stored again. Remove them from the host's participant list first. A run
that commits after an erasure of the same person (two requests at once) also stores the ref again; run the erasure
again after the host has removed them.

`forgetScope(DrawScope)` deletes every draw of a scope the host deletes.

## Retention

Superseded versions are deleted by `nowo:draw-kit:purge` after `retention.superseded_days` (default 30). The current
version stays until the host forgets the scope.
