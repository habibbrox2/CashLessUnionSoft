# ADR: MCP access is superadmin-only with a deployment-token exception

- Date: 2026-12-17
- Status: accepted

## Context
The PHP MCP implementation exposed `/mcp` and `/api/mcp/*` with signature support for a superadmin check (`requireMcpAuth(..., $requireSuperadmin)`), but no route enabled it, `LoginController` issued MCP session tokens to every logged-in user, and `/mcp/token` returned those tokens to any logged-in session. The shared `MCP_API_TOKEN` secret is also the documented credential for direct API/OAuth connector integrations and is provisioned through CI secrets.

## Decision
1. Treat MCP access as superadmin-only. Every `/mcp` and `/api/mcp/*` route protected by `requireMcpAuth` passes `$requireSuperadmin = true`.
2. Issue session-based MCP access tokens at login only for logged-in superadmins (`role_id <= 1`), and clear any MCP session token keys for non-superadmin logins.
3. Restrict `/mcp/token` to logged-in superadmins (401 unauthenticated, 403 authenticated non-superadmin).
4. Treat `MCP_API_TOKEN` as a trusted deployment-level exception: it is operator-provisioned and is accepted as a superadmin-equivalent credential for MCP access. OAuth access tokens minted after authorizing with that same token inherit the same trust.
5. Hardened OAuth flow: DCR validates redirect URIs + best-effort stale-client cleanup; consent page displays client name and redirect host; token responses and all MCP/OAuth JSON responses set `Cache-Control: no-store` + `Pragma: no-cache`; `/mcp` validates `Content-Type: application/json` and sanitizes exception messages; MCP base URL falls back to `APP_URL` (no `HTTP_HOST` trust by default); `MCP_SIGNING_SECRET` minimum 32 chars, fallback to `MCP_API_TOKEN` disabled if shorter; `submit_certificate_application` validates `certificate_type` against registered types.
6. Expanded unit test coverage in CI (CI now runs `McpAuthHelperTest`, `McpOAuthServiceTest`, `McpRpcHelperTest`, `AuthManagerLoginBugTest`, `LoginServiceTest`).
7. The five MCP tools re-landed from the orphaned `feat/mcp-api` history (PR #30) inherit this decision: their REST routes call `requireMcpAuth(null, true)`; the registry now exposes 12 tools and the order is asserted in `McpRpcHelperTest`. PR #28 (original branch) was closed as superseded because it has no common ancestor with `main`.
8. Admin-facing MCP tools added 2026-12 (`get_union_details`, `list_applications`, `get_dashboard_stats`, `review_application`) are superadmin-gated like every other MCP route. `review_application` (approve/reject with mandatory reason) reuses the existing approval workflow and persists its reason/notes to the `application_approvals` audit trail; every tool invocation is additionally audit-logged server-side (`MCP_AUDIT`: tool, actor mode, duration, outcome class — never arguments). The MCP surface also gained per-IP rate limiting (429 + `Retry-After`), a 256 KB request-body cap (413), and a stable tool-error taxonomy (`invalid_arguments` vs sanitized `tool_execution_failed`).

## Alternatives
- Require a superadmin web session even when `MCP_API_TOKEN` is presented. Rejected because it would break the documented direct Bearer usage and ChatGPT/Gemini OAuth connector flows, which do not carry a browser session.
- Per-user MCP access scoped by each user's union. Not chosen here; it requires a separate tenant-scoping design for caller-supplied `union_id` values and per-user client credentials.

## Consequences
- Non-superadmin users can no longer obtain or use session-based MCP tokens, and all MCP routes reject non-superadmin sessions when `MCP_API_TOKEN` is not configured.
- Direct API and OAuth integrations using `MCP_API_TOKEN` continue to work unchanged. Possession of `MCP_API_TOKEN` remains equivalent to superadmin MCP access, so it must stay only in server `.env` and CI secrets.
- When `MCP_API_TOKEN` is configured, it remains the active credential branch; session tokens are not consulted. The session-token branch is defense-in-depth for deployments without the env token.
- Rollback: revert the edits to `app/Helpers/mcp_auth.php`, `app/Http/Controllers/McpApiController.php`, `app/Http/Controllers/LoginController.php`, `app/Helpers/mcp_rpc.php`, `app/Helpers/api_response.php`, `app/Models/ApplicationManager.php`, `app/Services/ApplicationService.php`, `app/Services/McpOAuthService.php`, `tests/Unit/McpOAuthServiceTest.php`, `tests/Unit/McpRpcHelperTest.php`, `.github/workflows/ci.yml`, and associated docs.

## Evidence
- `app/Helpers/mcp_auth.php` (`isMcpSessionSuperadmin`, `requireMcpAuth`, `getMcpSigningSecret` 32-char minimum)
- `app/Http/Controllers/McpApiController.php` (all `requireMcpAuth(..., true)` calls, `/mcp/token` POST with role checks, `/mcp/token-callback` protected, consent page with client info, Cache-Control headers, base URL fallback, tool input validation)
- `app/Http/Controllers/LoginController.php` (superadmin-only token issuance and cleanup)
- `app/Helpers/mcp_rpc.php` (sanitized tool error messages)
- `app/Helpers/api_response.php` (Cache-Control headers on all JSON responses)
- `app/Models/ApplicationManager.php` (extra_data JSON normalization in createApplication)
- `app/Services/ApplicationService.php` (extra_data JSON normalization in updateApplication)
- `app/Services/McpOAuthService.php` (McpOAuthStore::purgeExpired, cleanupEmptyClients, signing secret 32-char minimum)
- `tests/Unit/McpAuthHelperTest.php` (`testIsMcpSessionSuperadmin`)
- `tests/Unit/McpOAuthServiceTest.php` (updated in-memory store for new interface, signing secret 32 chars)
- `tests/Unit/McpRpcHelperTest.php` (updated tool order expectation and error message expectation)
- `.github/workflows/ci.yml` (added PHPUnit unit test step)
- Related audit findings: H1–H4, M1–M7, F10–F13, 2026-12-17 PHP MCP audit.
