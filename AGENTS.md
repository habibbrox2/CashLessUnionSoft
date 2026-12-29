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
- **Never modify `resources/views/pdf/birth/birth_certificate.twig`** — owner
  directive (2026-12-29): no AI agent may edit this certificate template for
  any reason; treat it as read-only.

## Git conventions

- Feature branches from `main`; PRs with CI (`.github/workflows/ci.yml`);
  commit prefixes: `feat:`, `fix:`, `docs:`, `ci:`, `chore:`, `refactor:`,
  `test:`, `design:`.
- History note: `main` was re-rooted (no common ancestor with pre-2026-12
  branches); land old work via cherry-pick, never by merging orphaned branches.

## Testing & Quality Gate

- After every source-code change, run an independent review of the diff and command-backed tests relevant to the changed behavior.
- Start with focused tests for the affected module, then run the broader applicable test suite when practical. Run PHP syntax checks for changed PHP files; run the MCP TypeScript build and tests when files under `mcp-server/` change.
- Before testing, identify required environment variables and test database settings. Use dedicated test databases only; never point automated tests at production or a live user database.
- Do not weaken, skip, delete, or rewrite failing tests merely to obtain a green result. Investigate failures and report pre-existing failures separately from regressions.
- If a required test command, dependency, service, or environment is unavailable, report the exact limitation and mark that check as not run. Never claim tests passed unless command output confirms success.
- Review the final diff for unintended changes, secrets, debug code, generated files, and accidental data exposure. Preserve unrelated user changes.
- Summarize the commands executed, pass/fail results, skipped checks, and any remaining risks in the task report. Do not commit or push test fixes without the approval required by the Git conventions above.

## Local Server & Environment Management

- Treat ALIF-HOME and DESKTOP-OFFICE as separate environments. Verify the active device, project path, runtime versions, configuration source, and database target before running commands; do not assume paths or installed dependencies are identical.
- Prefer the project's documented router and startup commands. Before starting a server, check whether the intended port is already in use and identify the owning process. Do not start duplicate instances or terminate an unknown process.
- Bind development servers to loopback (127.0.0.1) by default. Do not expose a server on a LAN/public interface, open firewall ports, create or modify tunnels, or change router/network settings without explicit user approval.
- Keep local development configuration separate from production configuration. Never display, copy into reports, or log credentials, tokens, private keys, or complete secret values from `.env` or other secret stores.
- Do not silently change PHP, Node.js, Composer, npm, database, service, PATH, or system-wide configuration. Back up the original configuration and obtain approval before system-wide or potentially disruptive changes.
- When starting a long-running server, record the exact command, bind address, port, process/session identifier, and log location. Verify readiness with HTTP or protocol-level smoke tests; report the tested URLs and status codes.
- Stop only the server process started for the current task, after confirming its identity. Do not kill processes by broad name or terminate unrelated services.
- Do not configure login auto-start, scheduled tasks, persistent background services, or automatic deployment unless explicitly approved.

## Agent Handoff & Continuity Protocol

- When work is paused, delegated, handed to another agent, or cannot be completed in the current session, create or update `docs/agent-handoff.md` with a concise, factual handoff.
- The handoff must include: task objective and scope; current status; verified completed work; files changed and backup locations; commands and tests run with results; active server/process details when relevant; blockers and unresolved questions; the exact next safe action; and approvals still required.
- Clearly distinguish verified facts from assumptions and pending checks. Include timestamps and identify the environment (ALIF-HOME or DESKTOP-OFFICE) and project path.
- Never include passwords, API keys, access tokens, private keys, service-account contents, or personal data in handoff notes. Refer to secret variable names or secure storage locations only.
- The receiving agent must read `AGENTS.md`, relevant project memory under `docs/`, and the latest handoff before continuing. It must independently verify the current Git state, changed files, running processes, and relevant environment before acting.
- Continue from the recorded checkpoint; do not repeat completed or destructive steps blindly. If the handoff is stale, contradictory, or missing critical evidence, perform read-only verification first.
- Handoff notes do not grant permission. Preserve all existing approval boundaries: no commit, push, merge, deploy, destructive Git/database operation, external exposure, or system-wide configuration change without the required explicit approval.
