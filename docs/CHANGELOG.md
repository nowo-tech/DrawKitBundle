# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to
[Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

0.1.0: the first release. Domain, samplers, DBAL storage, Application operations, access pattern, events, audit,
console and GDPR operations; no controllers or templates (the Twig reveal component is planned for 0.2.0).

### Added

- **Draws over opaque participant references** (`ParticipantRef`, 1–128 bytes, compared byte for byte) in a host scope
  (`DrawScope` kind + id), with optional budget (`Money`, minor units + ISO 4217 currency, a label only) and exchange
  date (`ExchangeDate`).
- **Two modes** (`DrawMode`): `derangement` (default, uniform over every valid assignment) and `single_cycle` (one
  loop through everybody), per draw; `default_mode` for new draws.
- **Exclusions** (`ExclusionSet`, directed or `symmetric()`), at most `limits.max_exclusions_per_participant × n`;
  stored only as a SHA-256 digest.
- **Feasibility check** (`FeasibilityChecker`, Hopcroft–Karp perfect matching): impossible setups fail with
  `DRAW_003` before any random draw.
- **Uniform sampling** (`AssignmentSampler`): Fisher–Yates on `random_int()` (`CsprngRandomSource`) over the
  participants in byte order, rejection of invalid candidates up to `limits.max_attempts` (10 000), then the exact
  samplers (`ExactDerangementSampler`, O(2ⁿ·n), n ≤ 16; `ExactCycleSampler`, n ≤ 14); above the caps `DRAW_004`.
  Post-condition verifier (`AssignmentVerifier`) before anything is stored.
- **Operations** (`DrawOperationsInterface`): `configure`, `run` (first draw and redo with `confirmRedraw` and the
  expected version), `revealOwn`, `status`, `viewAll` (off unless `security.organizer_can_view_all`), `forgetParticipant`,
  `forgetScope`, `exportParticipantData`, `purge`. Idempotency keys replay the stored result (`DRAW_008` when a key is
  reused with other participants or exclusions). `DrawResult::inferable` for groups of 3 or fewer or a single valid
  assignment; `DrawResult::etag()` for `If-Match`.
- **Storage**: tables `<prefix>draw`, `<prefix>draw_version`, `<prefix>draw_assignment` (default prefix `nowo_`),
  written through DBAL in transaction-doctrine write units with `SELECT … FOR UPDATE`; one draw per scope by unique key
  (`one_per_scope`, default true); unique recipient per version; `revealed_at` per assignment; read-only ORM mapping
  (XML default, attributes on request) and binary NO PAD collations on MySQL / MariaDB.
- **Access**: deny-by-default checker, `DrawKitAccessCheckerInterface` (`can`, `canForActor`, `actorFor`),
  `nowo_draw_kit.access_check` event (`DrawAccessCheckEvent::grant()` / `deny()`, a deny sticks), `DrawKitVoter` with
  `DRAW_CONFIGURE`, `DRAW_RUN`, `DRAW_REDO`, `DRAW_REVEAL`, `DRAW_VIEW_STATUS`, `DRAW_VIEW_ALL`; `allow_all` only with
  `allow_unauthenticated` (demos).
- **Ports** for DDD hosts: `ParticipantDirectoryInterface` (default identity), `DrawScopeResolverInterface`,
  `AssignmentCipherInterface` (seals each stored recipient with the context `draw|version|giver`),
  `DrawAuditSinkInterface`, `RandomSourceInterface` (`random_source` accepted only in `kernel.environment` test;
  `Testing\SeededRandomSource` for host tests).
- **Events** after commit: `DrawConfiguredEvent`, `DrawPerformedEvent`, `DrawRedoneEvent`, `AssignmentRevealedEvent`
  (giver only), `DrawParticipantForgottenEvent`. Audit (PSR-3, AuditKit bridge) of configure, run, redo, view_all,
  forget, forget_scope, purge; reveals logged at info (`audit.log_reveals`). No pair in any event, audit entry or log.
- **Console**: `nowo:draw-kit:status <draw-id>`, `nowo:draw-kit:forget-participant <ref> --yes`,
  `nowo:draw-kit:purge` (superseded versions older than `retention.superseded_days`, default 30).
- **Errors** `DRAW_000`…`DRAW_008`, `ACCESS_001` / `002` with translation keys `draw_kit.error.<code>` in en, es, ca,
  eu, gl, fr, pt, it, de, nl.
- Demo (Symfony 8.2, PHP 8.5, FrankenPHP worker, MySQL 9.7, UiKit + FormKit) with Playwright e2e and screenshots.
- CI: PHP 8.2–8.5 × Symfony 7.4 / 8.0 / 8.1 / 8.2, dependency floor, databases (SQLite, MySQL 8.4, MySQL 9.x,
  MariaDB 11.4, PostgreSQL 17), forward compatibility (PHP 8.6), demo smoke, e2e.
