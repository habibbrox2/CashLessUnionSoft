# Project Instructions

- Before non-trivial work, read this file and the project memory files under docs/.
- Keep architecture notes, decision records, and the development log current after substantial changes.
- Record only verified project facts. Mark unknown details as pending verification.
- Follow the global OpenCode quality gate: independent review plus command-backed tests after source-code changes.
- Preserve existing user changes. Do not commit, push, merge, deploy, or perform destructive Git operations without approval.
- Run /init in OpenCode to expand this scaffold into accurate project-specific guidance.

## Project overview (verified 2026-12-17)

Local Government (Union Parishad / Dhaka City Corporation) digital-union
system: online certificate applications, approval workflow, PDF certificates,
live chat, FCM push, and an MCP (Model Context Protocol) server for AI
assistants. Custom PHP MVC (no framework) + Twig + MariaDB (`mysqli`);
optional Node.js TypeScript MCP server in `mcp-server/`.

## Layout

- `public/index.php` — front controller; `bootstrap/` — autoload/config/router
- `app/Http/Controllers/`, `app/Models/`, `app/Services/`, `app/Helpers/`
- `config/` — env/db/csrf/security config (loaded recursively)
- `resources/views/` — Twig templates
- `database/migrations/` — SQL migrations (applied manually)
- `mcp-server/` — Node MCP server (Streamable HTTP + stdio)
- `tests/Unit/`, `tests/Integration/` — PHPUnit (bootstrap `tests/bootstrap.php`)
- `docs/` — `architecture.md`, `development-log.md`, `decisions/`,
  `security/php-mcp-oauth.md`, `MCP_SETUP_GUIDE.md` (বাংলা)

## Commands

```bash
composer install
php -S 127.0.0.1:8000 -t public
vendor/bin/phpunit --bootstrap tests/bootstrap.php tests/Unit/
php -l <file>
cd mcp-server && npm install && npm run build && npm test
```

`php` may not be on PATH on some machines (e.g. `C:\xampp\php\php.exe`).
DB-dependent tests skip without `TEST_DB_HOST` / `MCP_TEST_DB_HOST`.
There is no root `phpunit.xml`; pass `--bootstrap tests/bootstrap.php`.

## Hard constraints (do not regress)

- **MCP access is superadmin-only**: every `/mcp` and `/api/mcp/*` route calls
  `requireMcpAuth(..., true)`; session MCP tokens only for logged-in
  superadmins (`role_id <= 1`). `MCP_API_TOKEN` is a trusted
  deployment-level superadmin-equivalent secret (ADR
  `docs/decisions/20261217-mcp-superadmin-only.md`).
- CSRF protection on state-changing web requests; RBAC + union scoping;
  permission mutations restricted to Superadmin.
- `MCP_SIGNING_SECRET` >= 32 chars; `Cache-Control: no-store` +
  `Pragma: no-cache` on MCP/OAuth JSON responses; sanitized tool error
  messages; certificate download links HMAC-signed and short-lived.
- Never commit `.env`, tokens, service-account JSON, or personal data.
- PHP 8.2+ compatibility: no dynamic properties in classes (deprecated).

## Git conventions

- Feature branches from `main`; PRs with CI (`.github/workflows/ci.yml`);
  commit prefixes: `feat:`, `fix:`, `docs:`, `ci:`, `chore:`, `refactor:`,
  `test:`, `design:`.
- History note: `main` was re-rooted (no common ancestor with pre-2026-12
  branches); land old work via cherry-pick, never by merging orphaned branches.