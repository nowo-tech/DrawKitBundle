# Architecture

## Table of contents

- [Layers](#layers)
- [Architecture checks](#architecture-checks)
- [Flow of a run](#flow-of-a-run)
- [Feasibility](#feasibility)
- [Sampling](#sampling)
- [Uniformity argument](#uniformity-argument)
- [Exact samplers](#exact-samplers)
- [Post-conditions](#post-conditions)
- [Storage](#storage)

## Layers

```
src/Domain/            Draw, DrawVersion, Assignment, value objects, enums, events, exceptions, ports   (plain PHP)
src/Application/       DrawOperations, ParticipantGraph, FeasibilityChecker, AssignmentSampler,
                       ExactDerangementSampler, ExactCycleSampler, AssignmentVerifier, DrawKitSettings
src/Infrastructure/Dbal/        DbalDrawStore, DbalWriteRunner, DbalSql, TableNames, ConnectionOnlyRegistry
src/Infrastructure/Doctrine/    read-only entities (attributes) + XML twins, SchemaMetadataListener
src/Infrastructure/Random/      CsprngRandomSource (random_int)
src/Infrastructure/Support/     UUID v7 ids, PSR-3 audit sink, identity directory, any-scope resolver
src/Infrastructure/Symfony/     configuration tree, services, compiler passes, guard, voter, event, console
src/Bridge/AuditKit/            AuditKit audit sink
src/Testing/                    SeededRandomSource (host and bundle tests only)
```

## Architecture checks

`deptrac.yaml` enforces the layers with `--fail-on-uncovered` (REQ-ARCH-002): Domain depends on nothing but PSR
interfaces it declares; Application on Domain and PSR; Infrastructure on Doctrine, Symfony and transaction-doctrine;
nothing in `src/` depends on `Testing`. `tests/Architecture/SourceRulesTest` bans `rand`, `mt_rand`, `shuffle`,
`array_rand`, `uniqid`, `lcg_value`, `str_shuffle` in `src/` (only `CsprngRandomSource` calls `random_int`) and any
`persist` / `flush` / `clear` / `resetManager` call.

## Flow of a run

1. Load the draw, ask the gate (`DRAW_RUN`, or `DRAW_REDO` when a version exists or `expectedVersion > 0`).
2. Build the graph: size limits (`DRAW_001`), exclusion limit and duplicates / unknown / self exclusions (`DRAW_002`),
   membership through the directory (`DRAW_002`).
3. Feasibility (`DRAW_003`), sampling (`DRAW_003` / `DRAW_004`), verification. No transaction is open: pure CPU.
4. Write unit: lock the draw row, idempotency key, expected version (`DRAW_006`), confirmation (`DRAW_005`), supersede
   the current version, insert the new version and its assignments, advance the draw.
5. After the commit: event and audit.

## Feasibility

Givers and recipients form a bipartite graph (every participant minus self minus exclusions). A valid assignment
exists if and only if the graph has a perfect matching (Hall's theorem). `FeasibilityChecker` runs Hopcroft–Karp,
O(E·√n); without exclusions n ≥ 2 is always feasible. For `single_cycle` a perfect matching is necessary but not
sufficient (a Hamiltonian cycle is needed): the exact cycle sampler decides small groups, larger ones fail with
`DRAW_004` when the attempts run out.

## Sampling

```
participants sorted by bytes (input order never matters)
repeat up to limits.max_attempts:
    Fisher–Yates over 0..n-1 with random.int(0, i)
    derangement:  giver k → p[k]
    single_cycle: p[k] → p[(k+1) mod n]
    accept when no self pair and no excluded pair          (algorithm: rejection)
n ≤ exact cap → exact sampler                              (algorithm: exact_dp)
else DRAW_004
```

Expected attempts without exclusions: acceptance → 1/e for derangements (worst case 1/3 at n = 3); the chance of
10 000 failures is below 10⁻¹⁷⁶⁰. With one symmetric exclusion per person acceptance is about e⁻² for large n. The cost
of an attempt is O(n), bounded by `limits.max_participants`.

## Uniformity argument

Fisher–Yates with an unbiased source (`random_int()` rejects out-of-range values internally) yields each of the n!
permutations with probability 1/n!. The map permutation → candidate is a bijection (derangement mode) or n-to-1 onto
the (n−1)! cyclic orders (single-cycle mode: the n rotations of one order give the same cycle), so candidates are
uniform over all permutations, respectively all cycles. Conditioning a uniform distribution on "candidate valid"
gives the uniform distribution on the valid set; attempts are independent, so the accepted candidate is uniform
whatever the number of attempts. When the attempts run out the exact sampler, itself uniform, is used; the mixture of
two uniform distributions on the same set is uniform. `tests/Unit/Application/UniformityTest` checks this with
Pearson's chi-square (α = 0.001 for seeded runs, α = 10⁻⁶ for the production source): the 9 derangements of 4
people, 2 couples (4 valid), the mixed rejection + exact path, the exact sampler alone, and the 24 cycles of 5 people.

## Exact samplers

**Derangement** (`ExactDerangementSampler`): givers in canonical order; `C[mask]` = number of ways to complete the
assignment for givers popcount(mask)…n−1 when `mask` is the set of recipients already used. `C[0]` is the number of
valid assignments (≤ 16! < 2⁶³). Giver k takes recipient r with probability `C[mask ∪ r] / C[mask]` through
`random.int(0, C[mask] − 1)`, so each valid assignment has probability exactly 1 / C[0]. O(2ⁿ·n).

**Single cycle** (`ExactCycleSampler`): Hamiltonian-path counts from participant 0, `P[mask][v]` (paths that start at
0, visit `mask` and end at v), closed back to 0; the cycle is sampled backwards with the same proportional rule.
O(2ⁿ·n²). An exact count of 1 makes the result `inferable`.

## Post-conditions

`AssignmentVerifier` checks one recipient per giver, a bijection, no self or excluded pair and, in single-cycle mode,
one cycle. A violation is a bug: `LogicException`, nothing stored.

## Storage

Three tables written through DBAL only (see [INSTALLATION.md](INSTALLATION.md#create-the-tables)). The draw row is the
lock every write of a draw takes; the version and assignment rows are written once and only updated by a reveal
(`revealed_at`), an erasure (placeholder) or a supersede (`status`, `superseded_at`). Read-only ORM entities exist so
the host's schema tool and migrations see the tables; the bundle never writes through the ORM.
