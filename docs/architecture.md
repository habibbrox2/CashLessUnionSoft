# Architecture Notes

> Status: verified against source on 2026-12-17 (MCP superadmin-only + tool re-land work). Sections previously marked "Pending verification" have been completed from the repository; keep updating after structural changes.

## Project purpose

Local Government (Union Parishad / Dhaka South & North City Corporation) digital services system: online certificate applications (nagorik, trade, warish, character, etc.), approval workflow, PDF certificate generation, live chat, notifications, and an MCP (Model Context Protocol) server for AI assistants.

## Technology stack and runtime

- **Backend:** PHP 8.2 (CI tests on 8.2; local dev on 8.5), custom MVC (no framework), Composer autoloading (`app/` classmap).
- **Templating:** Twig 3 (`resources/views`).
- **Database:** MariaDB/MySQL via `mysqli` (prepared statements).
- **Key deps:** `mpdf` (PDF), `phpmailer` (email), `kreait/firebase-php` (FCM push), `ezyang/htmlpurifier`, `vlucas/phpdotenv`, barcode/QR generators.
- **Node.js 22:** `mcp-server/` TypeScript MCP server (Streamable HTTP + stdio) wrapping the PHP REST API.
- **Frontend:** Bootstrap 5, vanilla JS, service worker/offline assets in `public/`.

## Entry points and application startup

- Web root: `public/index.php` front controller; `bootstrap/autoload.php` (Composer + config loading), `bootstrap/app.php` (router registration and dispatch).
- Routes: `routes/web.php` plus controller-registered routes (e.g. `app/Http/Controllers/McpApiController.php` registers `/mcp`, `/api/mcp/*`, `/oauth/*`).
- CLI: `scripts/` maintenance scripts; PHPUnit via `tests/bootstrap.php`.
- Local dev server: `php -S 127.0.0.1:8000 -t public`.

## Major modules and boundaries

- `app/Http/Controllers/` — request handlers (admin web UI, login, MCP API/OAuth).
- `app/Models/` — data access (`ApplicationManager`, `UnionModel`, …).
- `app/Services/` — domain services (`ApplicationService`, `McpOAuthService`, `EmailQueueService`, …).
- `app/Helpers/` — cross-cutting helpers (`api_response.php`, `mcp_auth.php`, `mcp_rpc.php`, sanitization).
- `config/` — env/db/csrf/security config loaded recursively.
- `mcp-server/` — isolated Node MCP server; talks to PHP only over HTTP with Bearer tokens.

## Data model and persistence

Core tables: `users`, `roles`, `permissions`, `applications`, `business_meta`, `address`, `application_approvals`, `unions`, `post_offices`, certificate-type tables. MCP OAuth tables: `mcp_oauth_clients`, `mcp_oauth_codes`, `mcp_oauth_refresh_tokens` (migration `database/migrations/20261206_create_mcp_oauth_tables.sql`). Applications indexes: `2026_12_08_add_applications_indexes.sql`. Union field upgrade: `2026_12_05_upgrade_unions_fields.sql`.

## External services and integrations

- Firebase Cloud Messaging (push notifications).
- BDRIS (birth registration lookups, TLS-verified).
- SMTP email (queue service).
- AI assistants (ChatGPT/Gemini) via MCP: pure-PHP `/mcp` JSON-RPC or Node `mcp-server`.

## Build, test, and validation commands

- `composer install` / `composer validate --strict`
- `php -l` lint (CI lints all `*.php` excluding vendor/storage/node_modules).
- Unit tests: `vendor/bin/phpunit --bootstrap tests/bootstrap.php tests/Unit/` (DB-dependent tests skip without `TEST_DB_HOST`).
- Integration tests: `tests/Integration/` (require MySQL; e.g. `McpOAuthRepositoryIntegrationTest` needs `MCP_TEST_DB_HOST`).
- Node MCP server: `cd mcp-server && npm install && npm run build && npm test`.
- CI: `.github/workflows/ci.yml` (lint, debug-code scan, env-file guard, Node build/test, PHPUnit).

## Deployment and operations

- GitHub Actions deploy workflow (manual trigger) to shared/LiteSpeed hosting; `.env`-driven config; `public/.htaccess` must pass through the `Authorization` header for Bearer auth (see `docs/MCP_SETUP_GUIDE.md`).
- Migrations applied manually via `mysql < database/migrations/*.sql`; production rollout notes in `docs/security/php-mcp-oauth.md`.

## Security and compatibility constraints

- CSRF protection on state-changing web requests (MCP/OAuth JSON endpoints exempt where token-authenticated).
- RBAC + union scoping; permission mutations restricted to Superadmin.
- **MCP access is superadmin-only** (`requireMcpAuth(..., true)` on all `/mcp` and `/api/mcp/*` routes); `MCP_API_TOKEN` is a trusted deployment-level superadmin-equivalent secret (see ADR `docs/decisions/20261217-mcp-superadmin-only.md`).
- Signed, short-TTL certificate download links (`MCP_SIGNING_SECRET` >= 32 chars, `MCP_DOWNLOAD_TTL`).
- `Cache-Control: no-store`/`Pragma: no-cache` on all MCP/OAuth JSON responses; sanitized tool error messages; `APP_URL` base-URL fallback (no `HTTP_HOST` trust).
- PHP 8.2+ compatibility: no dynamic properties in test classes (deprecated).

## Open questions

- Whether the applications-index migration and MCP OAuth tables have been applied to the production database (pending verification).
- CI does not yet run DB-backed integration tests (no MySQL service); pending addition.

## Local birth registration MCP integration (2026-12-29)

The local birth registry is stored in `birth_applications` and is managed by `BirthController` through `BirthService` and `BirthApplicationModel`. It is distinct from generic certificate applications and from the external BDRIS CAPTCHA lookup integration. MCP exposes bounded list/search, detail, create, update, and explicitly confirmed delete operations through the same service layer; all `/api/mcp/births/*` endpoints retain superadmin-only MCP authentication. Internal BDRIS verification fields are never returned to MCP clients and are preserved server-side during updates. The existing frontend list endpoint retains its unpaginated behavior.


## Signed local birth PDF downloads (2026-12-29)

MCP clients request a birth PDF URL through `get_birth_pdf_download_link` using the superadmin-authenticated `/api/mcp/births/pdf-link` endpoint. The server signs `birth_pdf|{record_id}|{expires}` with the existing MCP signing secret (HMAC-SHA256). The download endpoint verifies the signature and expiry before invoking the existing `BirthService::generateBirthPdf()` implementation. TTL is clamped to 60–3600 seconds; URLs carry no bearer credential and responses are private/no-store. The feature is separate from the generic issued-certificate PDF flow.
