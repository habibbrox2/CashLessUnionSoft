# Contributing to CashLessUnionSoft

Thanks for your interest in contributing! This guide describes how to set up,
test, and submit changes to this Local Government digital-union system.

## Code of Conduct

Please be respectful and constructive in issues and pull requests.

## Getting started

1. Fork the repository and clone your fork.
2. `composer install`
3. `cp .env.example .env` and fill in your local database credentials and `APP_URL`.
4. Import the schema and apply migrations:
   ```bash
   mysql -u root -p cashless_lgdhaka < database/tdhuedhn_lgdhaka.sql
   mysql -u root -p cashless_lgdhaka < database/migrations/2026_12_05_upgrade_unions_fields.sql
   mysql -u root -p cashless_lgdhaka < database/migrations/20261206_create_mcp_oauth_tables.sql
   mysql -u root -p cashless_lgdhaka < database/migrations/2026_12_08_add_applications_indexes.sql
   ```
5. Run locally: `php -S 127.0.0.1:8000 -t public`
6. Optional (Node MCP server): `cd mcp-server && npm install && npm run build`

## Branches and pull requests

- Branch from `main` (e.g. `feat/...`, `fix/...`, `docs/...`).
- Do not push directly to `main`; open a pull request and let CI pass
  (`.github/workflows/ci.yml` lints PHP, scans for debug code, guards against
  accidental `.env` files, builds/tests `mcp-server`, and runs PHPUnit unit
  tests).
- Keep commits focused; use the repo's prefixes: `feat:`, `fix:`, `docs:`,
  `ci:`, `chore:`, `refactor:`, `test:`, `design:`.

## Tests

```bash
# Unit tests (no database required; DB-dependent tests skip)
vendor/bin/phpunit --bootstrap tests/bootstrap.php tests/Unit/

# Integration tests (require a MySQL test database)
vendor/bin/phpunit --bootstrap tests/bootstrap.php tests/Integration/

# Lint
php -l path/to/file.php

# Node MCP server
cd mcp-server && npm run build && npm test
```

DB-backed tests use `TEST_DB_HOST` / `MCP_TEST_DB_HOST`; they are skipped when
unset.

## Documentation

- Keep `docs/development-log.md` current with a concise entry for substantial
  work (summary, changed areas, decisions, validation commands, follow-up).
- Record meaningful decisions in `docs/decisions/` (see the template).
- Update `docs/architecture.md` after structural changes.
- User-facing MCP setup documentation is maintained in Bengali in
  `docs/MCP_SETUP_GUIDE.md`.

## Security constraints (must not regress)

- MCP access is **superadmin-only**; every `/mcp` and `/api/mcp/*` route calls
  `requireMcpAuth(..., true)`. See `docs/decisions/20261217-mcp-superadmin-only.md`.
- Never commit `.env`, tokens, service-account JSON, or personal data.
- Sanitize error messages returned to API/MCP clients; log details server-side.
- Follow CSRF, RBAC, and union-scoping conventions already present in the code.