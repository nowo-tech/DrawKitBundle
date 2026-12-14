# Draw Kit Bundle demo (Symfony 8.2, FrankenPHP worker, MySQL 9.7)

```bash
make up          # http://localhost:8271 (127.0.0.1 only)
make setup       # composer install + database schema (the bundle's three tables)
make reset-draw  # delete the draw of the demo plan (fresh start)
make down
```

Bundle 0.1.0 has no controllers or pages: like a real host (first consumer app: `PUT /plans/{id}/draw` and
`GET /plans/{id}/draw/me`), the demo exposes the bundle's application operations (`DrawOperationsInterface`) on its own
routes, with its own access mapping and participant directory:

- **Host ports** (`src/Draw`): `DemoAccessChecker` (`security.access_checker`: the organizer configures, runs, redoes
  and views the status; members reveal and view the status; nobody views every pair; the console only reads the
  status) and `DemoParticipantDirectory` (`participant_directory`: a member's participant ref is its username; only
  the five members may be drawn). Scope: `plan:demo`, one draw per scope.
- **Overview** (`/`): `DrawOperations::status()` for the signed-in user: version, mode, participant count, how many
  have looked ("3 of 5"), budget, date, drawn at, whether you take part, and the small-group warning. Never a pair.
- **Organize** (`/organizer`, `org`): a FormKit form (participants, budget, date, mode, couples to keep apart, redo
  confirmation, the expected version as a hidden field: the `If-Match` of a JSON API). Refusals come back as flash
  messages with the bundle's code and translated message (`[DRAW_005] …`, `[DRAW_006] …`, `[DRAW_003] …`).
- **My recipient** (`/reveal`, members): a POST with only a CSRF token; the answer page is sent with
  `Cache-Control: no-store, private` and shows only the signed-in member's recipient of the current version.

Users: `org`, `alice`, `bob`, `carol`, `dan`, `eve`, password `demo`. Console: `bin/console nowo:draw-kit:status
<draw-id>` (the demo checker lets the console read the status), `nowo:draw-kit:purge`,
`nowo:draw-kit:forget-participant <ref> --yes`.

FrankenPHP **worker mode** is the default (`FRANKENPHP_MODE=worker` in `.env`; `classic` + `docker compose up -d` to
switch). Dev stack: WebProfiler, DebugBundle, Twig Inspector, Hot Reload (dev/test only). See
[docs/DEMO-FRANKENPHP.md](../../docs/DEMO-FRANKENPHP.md).

```bash
make test             # lint:container, lint:twig
make verify           # HTTP 200 on /
make test-e2e         # Playwright (official image) after make up; starts from an empty draw (reset-draw)
make demo-screenshots # refresh ../../docs/images/demo/*.webp
```
