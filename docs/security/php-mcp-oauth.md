# PHP MCP OAuth 2.1 security migration

This change replaces stateless authorization-code and refresh-token grants with persistent, single-use grants.

## Production rollout

1. Take a full database backup and verify that it can be restored.
2. Apply `database/migrations/20261206_create_mcp_oauth_tables.sql` once to the application database.
3. Confirm the three tables exist: `mcp_oauth_clients`, `mcp_oauth_codes`, and `mcp_oauth_refresh_tokens`.
4. Confirm `MCP_API_TOKEN` is configured and generate a separate high-entropy `MCP_SIGNING_SECRET` (at least 32 random bytes; for example, `openssl rand -hex 32`).
5. Deploy the reviewed PHP code only after the schema is present.
6. Re-register MCP OAuth clients and reconnect them. Previously issued stateless authorization codes and refresh tokens are intentionally not migrated and will no longer be accepted.
7. Verify authorization-code exchange, PKCE S256, refresh rotation, and replay rejection in a staging environment before production use.

## Security properties

- Dynamic client registrations are stored in MariaDB/MySQL and redirect URIs are exact-match allowlisted.
- HTTPS redirect URIs are required, except HTTP loopback URIs for native clients.
- Authorization requires PKCE S256; the verifier follows RFC 7636 length and character constraints.
- Authorization codes and refresh tokens are random opaque values; only SHA-256 hashes are persisted.
- Authorization-code consumption and refresh-token rotation use InnoDB transactions and row locks.
- Refresh-token rotation atomically invalidates the previous token and stores its replacement.
- Access tokens remain short-lived HMAC-signed bearer tokens.
- All MCP routes enforce superadmin access (`requireMcpAuth(..., true)`); session MCP tokens are issued only to logged-in superadmins (`role_id <= 1`). `MCP_API_TOKEN` is a trusted deployment-level operator secret and is treated as superadmin-equivalent, including OAuth access tokens minted through that consent flow.
- DCR (`/oauth/register`) validates redirect URIs and runs best-effort cleanup of stale client rows (24h old with no codes/tokens).
- OAuth consent page displays client name and redirect host before prompting for `MCP_API_TOKEN`.
- All MCP/OAuth JSON responses set `Cache-Control: no-store, no-cache, must-revalidate, max-age=0` and `Pragma: no-cache`.
- `/mcp` endpoint validates `Content-Type: application/json` and sanitizes exception messages returned to clients.
- MCP base URL falls back to `APP_URL` (no `HTTP_HOST` trust by default) to avoid host-header injection.
- `MCP_SIGNING_SECRET` must be >= 32 characters; fallback to `MCP_API_TOKEN` is disabled if shorter.
- MCP tool `submit_certificate_application` validates `certificate_type` against registered certificate types.
- MCP routes are rate-limited per IP (default 120 requests/minute; file-based counters, fail-open when storage is unwritable) and answer over the limit with `429` plus a `Retry-After` header.
- `/mcp` request bodies are capped at 256 KB; larger bodies receive `413`.
- Tool failures use a stable error taxonomy: `invalid_arguments` (authored validation hints) versus `tool_execution_failed` (sanitized, details logged server-side only).
- Every tool invocation is audit-logged server-side (`MCP_AUDIT`: tool name, actor mode, duration, outcome class — never arguments). The `review_application` tool persists its reason/notes to the existing `application_approvals` audit trail.
- The five REST routes re-landed on `main` (PR #30: `/api/mcp/unions`, `/api/mcp/unions/resolve`, `/api/mcp/applications/warish/apply`, `/api/mcp/applications/details`, `/api/mcp/applications/search`) also enforce `requireMcpAuth(null, true)`; the MCP tool registry exposes 12 tools and its order is asserted in `tests/Unit/McpRpcHelperTest.php`.

## Rollback

Do not drop the three OAuth tables during rollback. Restoring the previous application code will not restore validity of tokens consumed or issued by the new implementation. Keep the database backup and migration records until rollback is no longer required.
