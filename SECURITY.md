# Security Policy

## Supported Versions

| Version | Supported          |
| ------- | ------------------ |
| 1.2.x   | :white_check_mark: |
| 1.1.x   | :x:                |
| 1.0.x   | :x:                |

## Reporting a Vulnerability

Please email <hrhabib.hrs@gmail.com> (or open a private GitHub Security
Advisory on this repository) if you spot a security issue. Include:

- A description of the issue and its impact;
- Steps to reproduce, including any request payloads;
- Affected versions and environment (PHP, MariaDB, hosting type).

You should receive an acknowledgement within a few days. Please do not open a
public issue for unfixed vulnerabilities.

## MCP and API security

The MCP surface (`/mcp`, `/api/mcp/*`, `/oauth/*`) is security-critical:

- All MCP routes enforce **superadmin-only** access (`requireMcpAuth(..., true)`);
  session MCP tokens are issued only to logged-in superadmins (`role_id <= 1`).
  See the ADR `docs/decisions/20261217-mcp-superadmin-only.md`.
- `MCP_API_TOKEN` is a deployment-level operator secret, treated as
  superadmin-equivalent. It must live only in server `.env` / CI secrets, never
  in client-side code, logs, or the repository.
- OAuth 2.1 with PKCE S256; dynamic client registration validates redirect
  URIs; codes and refresh tokens are stored only as SHA-256 hashes; refresh
  rotation is atomic and single-use.
- All MCP/OAuth JSON responses set `Cache-Control: no-store` and
  `Pragma: no-cache`; tool errors are sanitized; certificate download links are
  HMAC-signed and short-lived (`MCP_DOWNLOAD_TTL`, default 15 minutes).

Full properties and rollout notes: `docs/security/php-mcp-oauth.md`.

## Secrets handling

- `.env` is gitignored; production config is delivered via the GitHub Actions
  `ENV_FILE` secret (see `DEPLOYMENT.md`).
- Required MCP secrets: `MCP_API_TOKEN` (64-char random), `MCP_SIGNING_SECRET`
  (>= 32 chars), `APP_URL`.
- Firebase service account JSON must never be committed.