# FrankenPHP worker audit (`resetKernel = false`)

## Table of contents

- [Scope](#scope)
- [Findings](#findings)
- [Worker test](#worker-test)
- [Static analysis](#static-analysis)
- [Host rules](#host-rules)

## Scope

Every service the bundle registers, in a kernel kept alive between requests (REQ-RUNTIME-002).

## Findings

| Service | State | Verdict |
| --- | --- | --- |
| `DrawOperations`, samplers, checker, verifier | `final readonly`, constructor dependencies only | Stateless |
| `DbalDrawStore`, `DbalWriteRunner`, `TableNames` | Connection and names | Stateless |
| `DrawKitGuard`, `DrawKitVoter`, checkers | Read the token per call | Stateless |
| `CsprngRandomSource` | none | Stateless |
| `PsrLogAuditSink`, `AuditKitDrawAuditSink` | Logger / recorder | Stateless |
| Commands, `CommandSupport` | Translator | Stateless |
| `DrawAccessCheckEvent` | Per-call object | Not a service |

The bundle keeps no memo: no draw, ref, reveal or grant survives a call. Closures passed to the write runner are
called at once inside one write unit and never kept (annotated `@igor-ignore`).

## Worker test

`tests/Integration/Worker/WorkerModeTest`: one booted kernel (no debug), 60 requests, each configures, runs and
reveals as a granted actor, then the same actor is refused once the grant is gone; memory after the warm-up grows by
less than 2 MB.

## Static analysis

PHPStan with the `nowo-tech/phpstan-frankenphp` classic, worker-strict and hardening rulesets; Igor (`igor-php`)
reports no KO and no warning.

## Host rules

Keep your checker, directory, resolver and cipher stateless too, or reset them (`kernel.reset`).
