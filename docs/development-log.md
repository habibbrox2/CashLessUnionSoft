# Development Log

Append concise entries for substantial work. Keep this file factual and do not include credentials, personal data, or secrets.

## Entry template

### YYYY-MM-DD - Short title
- Summary:
- Changed areas:
- Decisions:
- Validation: exact commands and PASS / FAIL / BLOCKED status
- Follow-up:

### 2026-12-17 - Import uploaded data dump into local database
- Summary: Replaced the local `cashless_lgdhaka` database (previously seed/test data only) with the uploaded SQL dump from 2026-12-16.
- Changed areas: Local MariaDB `cashless_lgdhaka` data; no source files changed. Source dump copied to `database/backups/cashless_lgdhaka_import_20261216.sql`; pre-import local backup saved to `database/backups/cashless_lgdhaka_local_pre_import_20261217_010645.sql`.
- Decisions: Restored the dump as the local database baseline, then applied the repository migrations (`2026_12_05_upgrade_unions_fields.sql`, `20261206_create_mcp_oauth_tables.sql`, `2026_12_08_add_applications_indexes.sql`). The first two were already satisfied by the dump; the applications indexes were added because the dump lacked them.
- Validation: PASS - `mysql ... < cashless_lgdhaka.sql` imported cleanly; PHP verification showed 43 tables, exact row-count match for every table vs. a temporary staging import (0 mismatches), 0 column diffs, `check_certificate_slug` trigger present, 20 unions / 590 applications / 173 users / 1385 addresses, and valid UTF-8 Bengali values; `EXPLAIN` confirms the new applications index is used; temporary staging database dropped. (CLI smoke script emitted an unrelated PHP `session_start()` headers warning.)
- Follow-up: Old local accounts from the pre-import database exist only in the backup; pending unknown: whether these indexes/dump should also be applied to the remote/production database.

### 2026-12-17 - Enforce superadmin-only PHP MCP access (Part 1)
- Summary: Wired superadmin authorization for all Bearer-protected PHP MCP routes and restricted session MCP token issuance to superadmins. Kept `MCP_API_TOKEN` as a documented trusted deployment-level superadmin-equivalent exception.
- Changed areas: `app/Helpers/mcp_auth.php`, `app/Http/Controllers/McpApiController.php`, `app/Http/Controllers/LoginController.php`, `tests/Unit/McpAuthHelperTest.php`, `docs/MCP_SETUP_GUIDE.md`, `docs/security/php-mcp-oauth.md`, `docs/decisions/20261217-mcp-superadmin-only.md`.
- Decisions: ADR `docs/decisions/20261217-mcp-superadmin-only.md` — all `/mcp` and `/api/mcp/*` routes call `requireMcpAuth(..., true)`; only logged-in superadmins (`role_id <= 1`) receive session MCP tokens; `/mcp/token` returns 401/403 for unauthenticated/non-superadmin sessions; `MCP_API_TOKEN` (and OAuth access tokens derived from it) remains a deployment-level superadmin-equivalent exception.
- Validation: PASS — `php -l` on the four edited PHP files; `vendor/bin/phpunit --bootstrap tests/bootstrap.php tests/Unit/McpAuthHelperTest.php tests/Unit/McpOAuthServiceTest.php` (12 tests, 58 assertions); `vendor/bin/phpunit --bootstrap tests/bootstrap.php tests/Unit/AuthManagerLoginBugTest.php tests/Unit/LoginServiceTest.php` (20 tests, 26 assertions); static checks confirm all 7 `requireMcpAuth(` call sites pass `true`, `/mcp/token` gates precede token disclosure, and `mcp_access_token` is only assigned inside the superadmin branch. FAIL (pre-existing, unrelated) — `tests/Unit/McpRpcHelperTest.php` 1 of 2 tests failing (`testToolsListAndToolsCall` tool-order expectation: `list_addresses` vs `list_unions_with_addresses`; test and `app/Helpers/mcp_rpc.php` unmodified vs HEAD). BLOCKED — independent reviewer/review-debugger subagents could not run due to provider credit error ("Add credits to continue, or switch to a free model"); tester subagent completed. Integration tests and DB-writing `EmailQueueServiceTest` not run.
- Follow-up: rerun independent review when subagent model/credits are available; fix pre-existing `McpRpcHelperTest` tool-order drift separately; remaining audit findings (H1, M1–M7) unchanged.

### 2026-12-17 - Harden PHP MCP OAuth flow, rate limits, host-header defense, error hygiene, CI tests (Part 2)
- Summary: Implemented remaining audit findings from the 2026-12-17 read-only audit: H1 (timezone side effect removed from constructor), M1 (DCR with redirect validation + stale client cleanup), M2 (consent page shows client name/redirect host), M3 (base URL falls back to APP_URL, no HTTP_HOST trust by default), M4 (Cache-Control: no-store on all MCP/OAuth JSON responses), M5 (sanitized tool error messages), M6 (certificate_type whitelist in submit_certificate_application; extra_data JSON normalization), M7 (CI now runs PHPUnit unit tests), F10 (/mcp/token-callback protected), F12 (MCP_SIGNING_SECRET minimum 32 chars, fallback to MCP_API_TOKEN disabled if shorter), F13 (Content-Type validation on /mcp). Updated unit test stubs and expectations to match new interface and behavior.
- Changed areas: `app/Services/McpOAuthService.php` (purgeExpired, cleanupEmptyClients, signing secret 32-char minimum), `app/Http/Controllers/McpApiController.php` (DCR validation + cleanup, consent page client info, Cache-Control headers, base URL fallback, Content-Type check, tool input validation, /mcp/token POST, /mcp/token-callback protected), `app/Helpers/mcp_auth.php` (getMcpSigningSecret 32-char minimum), `app/Helpers/mcp_rpc.php` (sanitized exception messages), `app/Helpers/api_response.php` (Cache-Control on all JSON responses), `app/Models/ApplicationManager.php` (extra_data JSON normalization in createApplication), `app/Services/ApplicationService.php` (extra_data JSON normalization in updateApplication), `tests/Unit/McpOAuthServiceTest.php` (in-memory store implements new interface), `tests/Unit/McpRpcHelperTest.php` (tool order + error message expectation updated), `.github/workflows/ci.yml` (added PHPUnit unit test step), docs.
- Decisions: ADR updated with hardened properties and evidence; docs updated with security notes.
- Validation: PASS — `php -l` on all 10 edited PHP files; `vendor/bin/phpunit --bootstrap tests/bootstrap.php tests/Unit/` (39 tests, 96 assertions, 5 skipped, 0 failures). Remaining pre-existing DB-dependent integration test (`McpOAuthRepositoryIntegrationTest`) not run; `EmailQueueServiceTest` excluded (writes to DB).
- Follow-up: run integration tests in CI with MySQL service when available; monitor production for OAuth stale-client cleanup effectiveness.
