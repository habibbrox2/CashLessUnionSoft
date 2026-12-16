# Frequently Asked Questions

## MCP / AI assistant integrations

###### *Q*: How do I connect ChatGPT or Gemini to this system?

*A*: Use the MCP endpoint `https://yourdomain.com/mcp` with
`Authorization: Bearer <MCP_API_TOKEN>` and `Content-Type: application/json`.
Step-by-step instructions (including Gemini CLI and local stdio mode) are in
`docs/MCP_SETUP_GUIDE.md` (বাংলা) and `mcp-server/README.md`.

###### *Q*: I get `401 Unauthorized` from `/mcp` even with a token. What's wrong?

*A*: Check that the `Authorization: Bearer ...` header reaches PHP. On many
Apache/shared hosts you must add the header passthrough to `public/.htaccess`:

```apache
RewriteEngine On
RewriteCond %{HTTP:Authorization} .
RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]
```

Also verify the token matches `MCP_API_TOKEN` in the server `.env` exactly.

###### *Q*: Who can use the MCP server?

*A*: Superadmins only. Session-based MCP tokens are issued only to logged-in
superadmins (`role_id <= 1`), and all `/mcp` and `/api/mcp/*` routes enforce
`requireMcpAuth(..., true)`. The shared `MCP_API_TOKEN` is a
deployment-level operator secret and is treated as superadmin-equivalent. See
`docs/decisions/20261217-mcp-superadmin-only.md`.

###### *Q*: Which MCP tools are available?

*A*: 12 tools: `get_certificate_types`, `submit_certificate_application`,
`check_application_status`, `get_certificate_download_link`,
`list_unions_with_addresses`, `get_geo_addresses`, `list_addresses`,
`list_unions`, `resolve_union_from_address`, `submit_warish_application`,
`get_application_details`, `list_applications_by_identifier`. See
`docs/MCP_SETUP_GUIDE.md` for examples.

###### *Q*: How long are certificate download links valid?

*A*: They are HMAC-signed URLs that expire after `MCP_DOWNLOAD_TTL` seconds
(default 900 = 15 minutes). `MCP_SIGNING_SECRET` must be at least 32
characters.

## Database and migrations

###### *Q*: The MCP OAuth endpoints fail with missing tables.

*A*: Apply `database/migrations/20261206_create_mcp_oauth_tables.sql`
(creates `mcp_oauth_clients`, `mcp_oauth_codes`, `mcp_oauth_refresh_tokens`),
then re-register MCP OAuth clients — old stateless grants are intentionally
rejected. See `docs/security/php-mcp-oauth.md`.

###### *Q*: Why are some PHPUnit tests skipped?

*A*: DB-dependent tests (`EmailQueueServiceTest`,
`McpOAuthRepositoryIntegrationTest`) require a test database
(`TEST_DB_HOST` / `MCP_TEST_DB_HOST`). They skip when those are unset.

## General

###### *Q*: How do I run the app locally?

*A*: `composer install`, `cp .env.example .env`, import the schema plus
migrations, then `php -S 127.0.0.1:8000 -t public`. See `CONTRIBUTING.md` and
`README.md`.