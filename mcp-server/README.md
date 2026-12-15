# CashLessUnionSoft Remote MCP Server

Model Context Protocol (MCP) server for **CashLessUnionSoft** supporting both **Streamable HTTP** (for ChatGPT & remote Gemini agents) and **stdio** (for local Gemini CLI / Antigravity).

## 1. Setup

1. In the root PHP `.env` file, set a strong random `MCP_API_TOKEN`:
   ```env
   MCP_API_TOKEN=replace-with-64-char-secret
   MCP_SIGNING_SECRET=replace-with-another-secret
   MCP_DOWNLOAD_TTL=900
   ```
2. In `mcp-server/`, copy `.env.example` to `.env` and fill in matching values:
   ```env
   UNION_API_BASE_URL=https://your-union-domain.com
   MCP_API_TOKEN=replace-with-64-char-secret
   PORT=3100
   MCP_SERVER_AUTH_TOKEN=replace-with-client-bearer-token
   ```
3. Build and run:
   ```bash
   npm install
   npm run build
   npm start
   ```
   - Streamable HTTP endpoint: `http://localhost:3100/mcp`
   - Health check: `http://localhost:3100/health`
   - Local stdio mode: `npm run start:stdio`

## 2. Available MCP Tools

* get_certificate_types - Lists available certificate types.
* submit_certificate_application - Submits a new certificate application via /api/mcp/applications/{certificate_type}/apply.
* check_application_status - Checks application status by pplication_id, sonod_number, or identifier.
* get_certificate_download_link - Returns a time-limited, HMAC-signed PDF download link for approved certificates.
* list_unions - Lists/searches Union Parishads (returns union_id/union_code).
* esolve_union_from_address - Resolves likely union(s) from district/upazila/union/post-office address hints.
* submit_warish_application - Submits a Warish (succession) certificate application with members[].
* get_application_details - Returns full application details (including warish members when applicable).
* list_applications_by_identifier - Searches applications by phone/NID/name/application ID with pagination.

## 3. Connecting to ChatGPT & Gemini

* **ChatGPT (Developer Mode / Connectors):** Expose `https://your-mcp-domain.com/mcp` over HTTPS (e.g. Nginx reverse proxy or Cloudflare Tunnel) and add it as an MCP connector with Bearer token `MCP_SERVER_AUTH_TOKEN`.
* **Gemini CLI / Antigravity (local stdio):**
  ```json
  {
    "mcpServers": {
      "cashless-union": {
        "command": "node",
        "args": ["g:/Web/CashLessUnionSoft/mcp-server/dist/index.js", "--stdio"],
        "env": {
          "UNION_API_BASE_URL": "http://localhost",
          "MCP_API_TOKEN": "your_64_char_secret_token"
        }
      }
    }
  }
  ```
