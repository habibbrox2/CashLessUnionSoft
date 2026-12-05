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

## Rollback

Do not drop the three OAuth tables during rollback. Restoring the previous application code will not restore validity of tokens consumed or issued by the new implementation. Keep the database backup and migration records until rollback is no longer required.
