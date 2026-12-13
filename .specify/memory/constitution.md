# DrawKitBundle Constitution

## Core Principles

### I. Documented integrator contract
Product behaviour lives in `docs/CONTRACT.md` (contract v1.0: owner answers Q-SK-1 … 14 and Beacon answers QB-SK-1 … 6
of 2026-11-24, plus the accepted 0.1.0 deviations), `specs/001-baseline/spec.md`, `docs/SPEC-DRIVEN-DEVELOPMENT.md`
and the integrator docs (`USAGE.md`, `CONFIGURATION.md`, `ARCHITECTURE.md`, `PRIVACY.md`). The code is the reference for
0.1.0; demos are illustrative unless promoted in the spec.

### II. Spec-first, test-proven
PHPUnit, PHPStan (level max, FrankenPHP rulesets) and Deptrac are the mechanical proof. Behavioural changes require
tests; the coverage of `src/` (including `src/Testing`) stays at 100 %.

### III. 100% code inventory traceability
Every production file under `src/` appears in `specs/001-baseline/code-inventory.md` with a semantic requirement id.
New, moved or removed files update the inventory in the same pull request.

### IV. Cursor + Spec Kit
GitHub Spec Kit is initialized with **Cursor Agent** (`cursor-agent`, scripts `sh`). Skills live in
`.cursor/skills/speckit-*`.

### V. Symfony compatibility
Follow the PHP (`>=8.2 <8.7`) and Symfony (`^7.4 || ^8.0`) ranges of `composer.json` and the README badges.

### VI. Standard by default, DDD opt-in
Works out of the box in a standard Symfony project (`DrawOperationsInterface`, identity directory, default resolver,
the host's checker); usable from a strict DDD / hexagonal host (own directory, scope resolver, checker, cipher, audit
sink, XML mapping, separate entity manager). Public contracts are interfaces and value objects without Symfony, Doctrine or
HTTP types; layers are checked by Deptrac. Both host kinds are tested.

### VII. Uniform, private, exact and fail closed
Draws are uniform over every valid assignment (CSPRNG only, proven by chi-square tests); infeasible setups fail
before any random draw; a version is written whole under the draw's row lock and a redo needs confirmation and the
expected version. The bundle never persists, flushes, clears or resets an entity manager (DBAL only). Identifiers
compare byte for byte; access is denied by default; a participant sees only their own recipient; events, audit and
logs never carry a pair.

### VIII. Worker-safe
FrankenPHP worker mode with the kernel kept alive and not reset: no request, user or tenant state in services and no memo; a
worker test proves flat memory and no grant leaking between requests.

## Governance
Amendments update this file, the baseline spec when principles affect behavior, and `docs/CHANGELOG.md` when
consumer-visible.

**Version**: 1.0.0 | **Ratified**: 2026-11-24 | **Last Amended**: 2026-11-24
