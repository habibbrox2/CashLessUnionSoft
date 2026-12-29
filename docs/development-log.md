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

### 2026-12-17 - MCP improvements: admin tools, robustness, Node parity
- Summary: Extended the MCP server with four superadmin-gated admin tools (`get_union_details`, `list_applications`, `get_dashboard_stats`, `review_application` with mandatory reason persisted to the approval audit trail), added per-IP rate limiting (429 + Retry-After, file-based, fail-open), a 256 KB `/mcp` body cap (413), a stable tool-error taxonomy, and server-side `MCP_AUDIT` tool-call logging. Mirrored the new tools into the Node `mcp-server` (zod) and extended its test.
- Changed areas: `app/Helpers/mcp_rpc.php` (4 tool definitions, error taxonomy), `app/Helpers/mcp_auth.php` (`mcp_rate_limit_check`, gate in `requireMcpAuth`), `app/Http/Controllers/McpApiController.php` (4 REST routes, 4 executor cases, audit wrapper, size caps), `mcp-server/src/server.ts` + `mcp-server/test/mcp.test.mjs` (parity + assertions), `tests/Unit/McpRpcHelperTest.php` (16-tool order, error taxonomy), `tests/Unit/McpAuthHelperTest.php` (rate limiter), docs.
- Decisions: ADR decision 8 — admin tools inherit superadmin-only access; review writes audited via `application_approvals`; rate limiting fails open on unwritable storage.
- Validation: PASS — `php -l` clean on edited PHP files; `vendor/bin/phpunit --bootstrap tests/bootstrap.php tests/Unit/` (40 tests, 107 assertions, 0 failures, 5 skipped DB-dependent); `mcp-server`: `npm run build` (tsc) clean and `npm test` 6/6 pass including the expanded 13-name parity assertion.
- Follow-up: commit/PR/merge pending user approval; production rollout unchanged (no new migrations required).

### 2026-12-17 - Final review fixes, merge PR #29, re-land MCP union/search/warish tools (PR #30), close #28
- Summary: Completed the review pass for the Part 1/Part 2 hardening, committed and merged it (#29), then re-landed the five new MCP tools from the orphaned `feat/mcp-api` history onto current `main` (#30) with the superadmin-only auth model applied.
- Changed areas: `app/Services/ApplicationService.php` (removed duplicated extra_data normalization block), `app/Models/ApplicationManager.php` (added missing extra_data JSON normalization in `createApplication`), `tests/Unit/McpOAuthServiceTest.php` (declared `$cachedTokens` property to remove PHP dynamic-property deprecation), `app/Http/Controllers/McpApiController.php` (five new routes/closures; all now call `requireMcpAuth(null, true)`), `app/Helpers/mcp_rpc.php` (five new tool definitions; 12-tool registry), `tests/Unit/McpRpcHelperTest.php` (12-tool order expectation), `mcp-server/src/server.ts` + `mcp-server/README.md` (zod registrations and tool docs), docs.
- Decisions: PR #28 could not be merged directly because `feat/mcp-api` has no common ancestor with `main` (unrelated histories after the history rewrite) and its routes predated the superadmin-only policy; its single feature commit was cherry-picked onto `main` as `feat/mcp-union-search-tools`, adapted (`requireMcpAuth(null, true)` on all new routes), merged (#30), and #28 closed as superseded.
- Validation: PASS — `php -l` clean on edited PHP files; `vendor/bin/phpunit --bootstrap tests/bootstrap.php tests/Unit/` (39 tests, 96 assertions, 0 failures, 5 skipped DB-dependent); CI "Test & Lint" (incl. Node `mcp-server` build/test) passed on #29 and #30; #29 merged at `0c3775f`, #30 merged at `32139fa`; #28 closed.
- Follow-up: none outstanding for this work item; production rollout still requires applying `database/migrations/20261206_create_mcp_oauth_tables.sql` and re-registering OAuth clients.


## 2026-12-29 — Local Birth Registration MCP Tools (ALIF-HOME)

- Confirmed the frontend birth workflow uses `birth_applications`, `BirthController`, `BirthService`, and `BirthApplicationModel`; it is separate from the generic certificate `applications` workflow and from the BDRIS CAPTCHA lookup flow.
- Added five MCP tools to both the PHP stateless MCP registry/executor and the Node MCP server: `list_birth_records`, `get_birth_record`, `create_birth_record`, `update_birth_record`, and `delete_birth_record`.
- Added superadmin-protected REST endpoints under `/api/mcp/births/*`; create/update delegate to the existing `BirthService` to retain frontend validation/date normalization. Search uses prepared statements and bounded pagination (max 100); record detail excludes internal BDRIS verification fields. Update preserves those fields server-side. Delete requires the exact confirmation value `DELETE` and a prior explicit user confirmation.
- Preserved the existing frontend `/api/births` behavior: calling `formatBirthList()` without MCP pagination arguments still returns the full list.
- Validation: PHP lint passed for modified PHP files; focused PHPUnit passed (3 tests, 26 assertions); TypeScript MCP build passed; Node MCP tests passed (4 tests). `git diff --check` and final Git status still need final confirmation.
- No database migration or live DB write was performed. No commit, push, merge, or deploy performed. Existing unrelated/uncommitted `get_fee_info` fix and regression test were preserved.


## 2026-12-29 — Signed Birth PDF MCP Download

- Added `get_birth_pdf_download_link` to PHP and Node MCP registries/executors.
- Added authenticated link-generation endpoint `/api/mcp/births/pdf-link` and public signed-download endpoint `/api/mcp/births/pdf/{id}`. Link generation requires MCP superadmin auth; PDF retrieval verifies an HMAC-SHA256 signature bound to `birth_pdf|record_id|expires` before checking the record and invoking the existing `BirthService::generateBirthPdf()` flow.
- Reuses the configured MCP signing secret and `MCP_DOWNLOAD_TTL`, clamped to 60–3600 seconds (default 900). Signed download responses are marked private/no-store; no bearer token is embedded in the URL.
- Added unit coverage for valid, tampered, mismatched-record, expired and URL-generation cases, plus Node/PHP tool registry assertions.
- No PDF was generated from live personal data; no DB writes. No commit, push, merge, or deploy.


## 2026-12-29 — MCP Admin and Certificate PDF Runtime Error Fixes

- Fixed `/admin/mcp/clients` and `/admin/mcp/logs` guard to use the actual `AuthService` API: `requireLogin()` (which enforces session inactivity via `getCurrentUserId()`) and `getUserData(false)`. Removed calls to nonexistent `checkSessionValidity()` and `getSessionUserData()`; retained the role_id 1–2 access policy.
- Fixed stateless MCP `regenerate_certificate_pdf` executor: removed the undefined `mcpDownloadSignature()` call and now uses the existing `buildSignedCertificateUrl()` helper. Generated URLs now match the registered download route (`/api/mcp/certificates/download/{type}/{lang}/{sonod}` with `expires` and `token`), rather than the invalid `sig` query format. TTL is bounded to 60–3600 seconds.
- Added `McpControllerCompatibilityTest` to guard both integration contracts.
- Validation: PHP lint passed for both controllers and new test; focused PHPUnit passed (11 tests, 88 assertions); `git diff --check` passed.
- Local worktree only. No production server edits, database changes, commit, push, merge, or deploy performed.

## 2026-12-29 — Birth Form Office/Address MCP Options (ALIF-HOME)

- Added superadmin-only `GET /api/mcp/births/office-address-options` plus RPC/Node tool `get_birth_office_address_options`, mirroring the frontend birth form (`form.twig`) data sources: `geo_location` cascade via `GeoService::getGeoData()` (geo_order 1=district, 2=upazila, 3=union; `parent_geo_id`, 0 = districts) for `district_office_*`/`upazila_office_*`/`union_office_*` and place-of-birth district names, permanent-address autocomplete via `BirthApplicationModel::searchAddresses()` (`q`, min 2 chars), and the frontend hard-coded country list (EN/BN pairs).
- `office_name_en`/`office_name_bn` remain caller-supplied record fields (as in the form, where they are text inputs / BDRIS-prefilled); this route supplies the exact DB `name_en`/`name_bn` strings to fill the office cascade fields.
- Owner directive recorded in `AGENTS.md`: `resources/views/pdf/birth/birth_certificate.twig` must never be modified by any AI agent. This change does not touch that file.
- Validation: PHP lint clean; full PHPUnit 59 tests / 157 assertions passed (16 DB-dependent skipped); Node MCP build + 6/6 tests passed. No DB migration or schema change. Review follow-ups applied: trim-only `q` (no HTML escaping, frontend parity), strict numeric `geo_order` validation, and `parent_geo_id` required (>0) for geo_order 2/3.
