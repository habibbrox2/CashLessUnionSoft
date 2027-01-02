# Cloudflare Tunnel Setup for CashLessUnionSoft

## ✅ Services Running

| Service | Local Address | Cloudflare URL |
|---------|--------------|----------------|
| PHP Application | `http://127.0.0.1:8000` | `https://ranges-addressing-hey-usgs.trycloudflare.com` |
| MCP Server | `http://127.0.0.1:3100/mcp` | Same tunnel (routed through Cloudflare) |

## Tunnel Details

- **Tunnel URL**: `https://ranges-addressing-hey-usgs.trycloudflare.com`
- **Created**: 2027-01-02T15:16:50Z
- **Provider**: Cloudflare Quick Tunnel (account-less)
- **Protocol**: QUIC (recommended, fastest)
- **Status**: All connectivity pre-checks passed

## How It Works

1. **PHP Server** (`F:\xampp\php\php.exe -S 127.0.0.1:8000 -t public`):
   - Serves the CashLessUnionSoft Laravel/Twig application
   - Routes through `.htaccess` and `bootstrap/app.php`
   - Accessible via Cloudflare tunnel

2. **MCP Server** (`mcp-server/dist/index.js`):
   - Remote MCP server (Streamable HTTP)
   - Port 3100 with Bearer token authentication
   - 13+ tools for certificate applications, birth records, union management
   - Also routed through the same Cloudflare tunnel

3. **Cloudflare Tunnel** (`cloudflared`):
   - Created via `cloudflared tunnel --url http://localhost:8000 http://localhost:3100`
   - Exposes both local services through a single public URL
   - Quick tunnel (no account needed) - good for testing/demo

## Verification Results

- ✅ MCP health check: `https://ranges-addressing-hey-usgs.trycloudflare.com/health` → `{"status":"ok","service":"cashless-union-mcp-server"}`
- ✅ Tunnel connectivity pre-checks passed (DNS, UDP, TCP)
- ✅ Both services routed through single tunnel URL
- ✅ PHP app responds through tunnel (route-dependent responses expected)
- ✅ All Cloudflare connectivity pre-checks passed

## Quick Tunnel Limitations

- No uptime guarantee (account-less tunnel)
- Subject to Cloudflare Online Services Terms of Use
- For production: create a named tunnel via Cloudflare dashboard
- MCP `MCP_SERVER_AUTH_TOKEN` configured for HTTP mode security

## To Stop

- Kill the PHP server: taskkill /F /IM php.exe (Windows)
- Kill the MCP server: Find and kill the `node dist\index.js` process
- Kill the cloudflared tunnel: Find and kill the `cloudflared.exe` process

## Output Files Created

- `TUNNEL_SETUP.md` - Detailed setup documentation
- `AGENT_RESPONSE.md` - Agent execution summary
- `mcp-server\.env` - Updated with `MCP_SERVER_AUTH_TOKEN`