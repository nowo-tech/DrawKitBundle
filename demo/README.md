# Draw Kit Bundle demos

| Demo | Symfony | PHP | Database | URL |
|---|---|---|---|---|
| `symfony8` | 8.2 | 8.5 | MySQL 9.7 | http://localhost:8271 |

```bash
make up-symfony8      # prints "Demo started at: http://localhost:8271"
make setup-symfony8   # composer install + database
make down-symfony8
```

- FrankenPHP **worker mode** by default (`FRANKENPHP_MODE=worker`: kernel kept alive, not reset between requests);
  `classic` in `.env` + recreate.
- Pages use **UiKit**'s demo platform layout, default theme and form theme (REQ-DEMO-014: no CSS framework, no CDN);
  the login, organizer and reveal forms are **FormKit** forms with the `demo` profile and CSRF (REQ-DEMO-015).
- Bundle 0.1.0 ships no controllers: the demo is the host. It maps its users to draw permissions
  (`App\Draw\DemoAccessChecker`), its members to participant refs (`App\Draw\DemoParticipantDirectory`) and exposes
  the bundle's operations on its own pages: status (`/`), organize (`/organizer`) and reveal own (`/reveal`).
- Users: `org` (organizer) and the members `alice`, `bob`, `carol`, `dan`, `eve`; password `demo` for all.
- The port is bound to 127.0.0.1. MySQL 9.7 runs on the private Compose network (no published port, demo credentials).
- `make demo-smoke` from the repository root boots each demo in turn and expects HTTP 200 (REQ-TEST-011).

See [DEMO-FRANKENPHP.md](../docs/DEMO-FRANKENPHP.md).
