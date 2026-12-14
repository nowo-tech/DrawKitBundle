# Demo with FrankenPHP (worker mode)

## Table of contents

- [Run it in development](#run-it-in-development)
- [What the demo shows](#what-the-demo-shows)
- [Run it in production mode](#run-it-in-production-mode)
- [Services](#services)
- [PHP version policy](#php-version-policy)
- [Worker and classic mode](#worker-and-classic-mode)
- [Development tools](#development-tools)
- [Bundle registration](#bundle-registration)
- [Makefile targets](#makefile-targets)
- [Timeouts](#timeouts)
- [Troubleshooting](#troubleshooting)

## Run it in development

```bash
cd demo/symfony8
make up          # http://localhost:8271 (bound to 127.0.0.1); last line: "Demo started at: http://localhost:8271"
make setup       # composer install + database schema
make reset-draw  # delete the draw of the demo plan (fresh start)
make down
```

From the repository root: `make -C demo up-symfony8`, `make demo-smoke` (boots the demo, expects HTTP 200 on `/`,
REQ-TEST-011), `make test-e2e` (Playwright, demo running) and `make demo-screenshots` (refreshes
`docs/images/demo/*.webp`).

## What the demo shows

0.1.0 has no controllers or pages of its own (Q-DK-8), so the demo is a host that exposes the bundle's application
operations on its own routes, the way the first consumer app maps `PUT /plans/{id}/draw` and `GET /plans/{id}/draw/me`:

- **Host ports** (`src/Draw`): `DemoAccessChecker` (the organizer `org` configures, runs, redoes and views the status;
  the members reveal their own recipient and view the status; nobody views every pair; the console only reads the
  status) and `DemoParticipantDirectory` (a member's participant ref is its username; only the five members may be
  drawn). Scope `plan:demo`, one draw per scope.
- **Overview** (`/`): `DrawOperations::status()`: version, mode, participants, how many have looked, budget, date,
  drawn at, whether the signed-in user takes part, the small-group (inferable) warning. No pair, ever.
- **Organize** (`/organizer`): FormKit form with participants, budget, date, mode (uniform derangement or one single
  loop), couples to keep apart (symmetric exclusions), the redo confirmation and the expected version (hidden field,
  the `If-Match` of a JSON API). Refusals are flash messages with the bundle code and its translated message
  (`[DRAW_005]` redo not confirmed, `[DRAW_006]` stale page, `[DRAW_003]` impossible exclusions).
- **My recipient** (`/reveal`): a CSRF-protected POST; the answer is sent with `Cache-Control: no-store, private` and
  holds only the signed-in member's recipient of the current version. A redo invalidates earlier reveals.
- Users `org`, `alice`, `bob`, `carol`, `dan`, `eve`, password `demo` (in-memory, demo only). The organizer is not a
  participant and cannot see the pairs (`organizer_can_view_all: false`).

![Overview](images/demo/overview.webp)

| Organize | Reveal |
| --- | --- |
| ![Organize, light](images/demo/organizer-light.webp) | ![Reveal, light](images/demo/reveal-light.webp) |
| ![Organize, dark](images/demo/organizer-dark.webp) | ![Reveal, dark](images/demo/reveal-dark.webp) |

## Run it in production mode

The image is the same; the environment decides:

1. Copy `.env.example` to `.env` and set `APP_ENV=prod`, `APP_DEBUG=0`, `FRANKENPHP_MODE=worker` and a real
   `DATABASE_URL`.
2. Install without dev packages and warm the cache:

   ```bash
   docker compose run --rm --no-deps --entrypoint composer php install --no-dev --optimize-autoloader --no-interaction
   docker compose run --rm --no-deps --entrypoint php php bin/console cache:warmup --env=prod
   ```

3. Start it: `docker compose up -d`. The entrypoint keeps `docker/frankenphp/Caddyfile` (worker mode). Hot Reload, Twig
   Inspector, the Web Profiler and the Debug bundle are registered for `dev` / `test` only.
4. Put the server behind your TLS proxy, or set `SERVER_NAME` to your domain so Caddy obtains a certificate.

## Services

| Service | Image | Notes |
| --- | --- | --- |
| `php` | `dunglas/frankenphp:1-php8.5-alpine` | Symfony 8.2; the bundle mounted from the repository root through a Composer path repository; public DNS servers pinned for Composer |
| `db` | `mysql:9.7` (no host port, REQ-DEMO-006; the MySQL line of the first consumer) | Demo credentials on the private Compose network (nothing secret in the repository) |

## PHP version policy

Symfony 8 demos run on the **newest PHP minor published in the official FrankenPHP images** that the demo's
`require.php` (`>=8.4,<8.7`) allows: today PHP **8.5**. The demo pins Symfony `8.2.*` (`extra.symfony.require`,
REQ-DEMO-012). When FrankenPHP ships a newer PHP and the constraint allows it, the image moves in a follow-up change
(REQ-DEMO-010).

## Worker and classic mode

`FRANKENPHP_MODE` lives in `.env` (template `.env.example`, default `worker`) and Compose passes it to the container;
it is not baked into the image.

- `worker` (default): `docker/frankenphp/Caddyfile`, `php_server { hot_reload; worker { file /app/public/index.php;
  watch } }`. The kernel boots once and is kept alive between requests, **without a kernel reset**: the setting the
  bundle is built and tested for ([FRANKENPHP-WORKER-AUDIT.md](FRANKENPHP-WORKER-AUDIT.md)).
- `classic`: the entrypoint uses `docker/frankenphp/Caddyfile.dev` (plain `php_server { hot_reload }`, one process per
  request).

Switch by editing `.env` and recreating the container (`docker compose up -d`); a plain `restart` does not reload the
environment and no rebuild is needed. `APP_SECRET` is generated into `.env` by the entrypoint on the first start.

## Development tools

| Tool | Package (`require-dev`) | Registered for |
| --- | --- | --- |
| Web Profiler (toolbar, `/_profiler`) | `symfony/web-profiler-bundle` | `dev`, `test` |
| Debug (`dump()` server) | `symfony/debug-bundle` | `dev` |
| Nowo Twig Inspector | `nowo-tech/twig-inspector-bundle` | `dev`, `test` |
| Nowo Hot Reload (`config/packages/dev/nowo_hot_reload.yaml`) | `nowo-tech/hot-reload-bundle` | `dev`, `test` |

`config/packages/dev/twig.yaml` turns the Twig cache off and `docker/php-dev.ini` sets `opcache.revalidate_freq=0`, so
changes show on refresh.

## Bundle registration

```php
// demo/symfony8/config/bundles.php
Nowo\DrawKitBundle\NowoDrawKitBundle::class => ['all' => true],
```

`config/packages/nowo_draw_kit.yaml` points the two host ports at the demo services
(`participant_directory: App\Draw\DemoParticipantDirectory`, `security.access_checker: App\Draw\DemoAccessChecker`)
and keeps every other default: one draw per scope, uniform derangements, `organizer_can_view_all: false`, superseded
versions kept 30 days, tables `nowo_draw`, `nowo_draw_version` and `nowo_draw_assignment` on the default entity
manager's connection (XML mapping, created by `doctrine:schema:update` in the entrypoint). Without a checker the
bundle denies everything. The shell is UiKit's demo layout with its default theme and form theme (no CSS framework, no
CDN; REQ-DEMO-014); the forms use the FormKit `demo` profile (REQ-DEMO-015).

## Makefile targets

`make -C demo/symfony8 help` lists them: `up`, `down`, `restart`, `build`, `ensure-up`, `install`, `setup`,
`db-schema`, `shell`, `logs`, `cache-clear`, `update-bundle`, `update-deps` (REQ-MAKE-008), `test` (container and Twig
lint), `test-coverage` (the same lint: the demo has no PHPUnit suite), `verify` (HTTP 200 on `/`), `reset-draw`,
`release-check` (`update-bundle`, `test`, `verify`), `test-e2e`, `demo-screenshots`.

## Timeouts

The bundle makes no outbound HTTP call and runs no subprocess. A draw is pure CPU bounded by the configuration
(`limits.max_participants` 500, `limits.max_attempts` 10 000, exact samplers capped at 16 / 14 people) and runs before
its single short write unit, so a request stays far below PHP `max_execution_time` and Caddy's write timeout; the
FrankenPHP and PHP defaults are kept ([CONFIGURATION.md](CONFIGURATION.md)).

## Troubleshooting

- `Demo not ready (HTTP 000)` right after `make up`: the first `composer install` runs inside the container; wait and
  run `make up` again.
- Composer DNS errors on WSL: the Compose file pins public DNS servers for the `php` service.
- `[DRAW_005]` on Organize: a draw exists; tick the redo confirmation. `[DRAW_006]`: the page was stale (someone redid
  the draw meanwhile); reload it.
- `403` on Organize or My recipient: the demo checker lets only `org` organize and only the five members reveal.
- Changes not visible in worker mode: `watch` restarts the workers on file changes; if a change is still not picked
  up, switch to `FRANKENPHP_MODE=classic` and recreate the container.
- No toolbar: check `APP_ENV=dev` and `APP_DEBUG=1` in `.env`, then recreate the container.
