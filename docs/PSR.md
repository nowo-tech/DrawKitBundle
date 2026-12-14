# PSR evaluation

| PSR | Decision | Where |
| --- | --- | --- |
| PSR-3 Logger | **Adopted** | Channel `draw_kit`; static messages with structured context (draw id, version, counts, digests, actor); never a pair; default audit sink |
| PSR-14 Event dispatcher | **Adopted** | Domain events dispatched through `Psr\EventDispatcher\EventDispatcherInterface` after commit |
| PSR-20 Clock | **Adopted** | Timestamps and purge cut-off read an injected clock (`MockClock` in tests) |
| PSR-11 Container | Not needed | No service locator |
| PSR-7 / 15 / 17 / 18 | Not applicable | No HTTP surface in 0.1 |
| PSR-6 / 16 Cache | Not applicable | No cache |
| PER Coding Style | **Adopted** | PHP-CS-Fixer `@PER-CS` base (REQ-CS-009) |
