import test from 'node:test';
import assert from 'node:assert/strict';
import http from 'node:http';
import { spawn } from 'node:child_process';
import { UnionApiClient } from '../dist/apiClient.js';

function startMockPhpBackend(expectedToken) {
  return new Promise((resolve) => {
    const server = http.createServer((req, res) => {
      if (req.headers.authorization !== `Bearer ${expectedToken}`) {
        res.writeHead(401, { 'Content-Type': 'application/json' });
        res.end(JSON.stringify({ status: 'error', message: 'Unauthorized' }));
        return;
      }

      const url = new URL(req.url, 'http://127.0.0.1');
      let body = '';
      req.on('data', (chunk) => { body += chunk; });
      req.on('end', () => {
        res.writeHead(200, { 'Content-Type': 'application/json' });

        if (url.pathname === '/api/mcp/certificate-types') {
          res.end(JSON.stringify({
            status: 'success',
            message: 'OK',
            data: { count: 1, types: [{ certificate_type: 'nagorik', name_bn: 'à¦¨à¦¾à¦—à¦°à¦¿à¦• à¦¸à¦¨à¦¦' }] },
          }));
          return;
        }

        if (url.pathname === '/api/mcp/applications/nagorik/apply' && req.method === 'POST') {
          const parsed = JSON.parse(body || '{}');
          res.end(JSON.stringify({
            status: 'success',
            message: 'Submitted',
            data: { status: 'success', application_id: 'TRK-1001', union_code: parsed.union_code },
          }));
          return;
        }

        if (url.pathname === '/api/mcp/applications/status') {
          res.end(JSON.stringify({
            status: 'success',
            message: 'Found',
            data: { application_id: url.searchParams.get('application_id'), status: 'approved', sonod_number: 'SN-55' },
          }));
          return;
        }

        if (url.pathname === '/api/mcp/certificates/download-link') {
          res.end(JSON.stringify({
            status: 'success',
            message: 'Link ready',
            data: { download_url: 'https://example.com/api/mcp/certificates/download/nagorik/bangla/SN-55?expires=9999999999&token=abc' },
          }));
          return;
        }

        res.writeHead(404, { 'Content-Type': 'application/json' });
        res.end(JSON.stringify({ status: 'error', message: 'Not found' }));
      });
    });

    server.listen(0, '127.0.0.1', () => {
      const addr = server.address();
      resolve({ server, baseUrl: `http://127.0.0.1:${addr.port}` });
    });
  });
}

function startMcpHttpProcess(port, envOverrides = {}) {
  return new Promise((resolve, reject) => {
    const child = spawn(process.execPath, ['dist/index.js'], {
      env: { ...process.env, PORT: String(port), ...envOverrides },
      stdio: ['ignore', 'pipe', 'pipe'],
    });

    let stderr = '';
    const timeout = setTimeout(() => {
      child.kill();
      reject(new Error(`MCP HTTP server failed to start in time. stderr: ${stderr}`));
    }, 5000);

    child.stdout.on('data', (chunk) => {
      if (chunk.toString().includes('listening on')) {
        clearTimeout(timeout);
        resolve(child);
      }
    });

    child.stderr.on('data', (chunk) => {
      stderr += chunk.toString();
    });

    child.on('exit', (code) => {
      if (code !== 0) {
        clearTimeout(timeout);
        reject(new Error(stderr || `MCP HTTP server exited with code ${code}`));
      }
    });
  });
}

function waitForExit(child, timeoutMs = 5000) {
  return new Promise((resolve, reject) => {
    let stderr = '';
    const timeout = setTimeout(() => {
      child.kill();
      reject(new Error(`Process did not exit in time. stderr: ${stderr}`));
    }, timeoutMs);

    child.stderr.on('data', (chunk) => {
      stderr += chunk.toString();
    });

    child.on('exit', (code, signal) => {
      clearTimeout(timeout);
      resolve({ code, signal, stderr });
    });
  });
}

test('UnionApiClient communicates with /api/mcp/* endpoints', async () => {
  const token = 'test-php-token';
  const { server, baseUrl } = await startMockPhpBackend(token);

  try {
    const client = new UnionApiClient(baseUrl, token);

    const types = await client.request('/api/mcp/certificate-types');
    assert.equal(types.data.count, 1);

    const apply = await client.request('/api/mcp/applications/nagorik/apply', {
      method: 'POST',
      body: { union_code: 'U001', name_bn: 'à¦•à¦°à¦¿à¦®' },
    });
    assert.equal(apply.data.application_id, 'TRK-1001');

    const status = await client.request('/api/mcp/applications/status', {
      query: { application_id: 'TRK-1001' },
    });
    assert.equal(status.data.sonod_number, 'SN-55');

    const link = await client.request('/api/mcp/certificates/download-link', {
      query: { sonod_number: 'SN-55', lang: 'bangla' },
    });
    assert.match(link.data.download_url, /\/api\/mcp\/certificates\/download\/nagorik\/bangla\/SN-55/);
  } finally {
    server.close();
  }
});


test('Remote MCP HTTP server refuses to start without a strong auth token', async () => {
  await assert.rejects(
    () => startMcpHttpProcess(3200, {
      UNION_API_BASE_URL: 'http://127.0.0.1:9999',
      MCP_API_TOKEN: 'dummy-php-token',
      MCP_SERVER_AUTH_TOKEN: '',
    }),
    /MCP_SERVER_AUTH_TOKEN is required for HTTP mode/,
  );

  await assert.rejects(
    () => startMcpHttpProcess(3201, {
      UNION_API_BASE_URL: 'http://127.0.0.1:9999',
      MCP_API_TOKEN: 'dummy-php-token',
      MCP_SERVER_AUTH_TOKEN: 'too-short',
    }),
    /MCP_SERVER_AUTH_TOKEN is required for HTTP mode/,
  );
});

test('Remote MCP HTTP server enforces auth and exposes the full tool parity set', async () => {
  const port = 3199;
  const serverAuthToken = 'test-mcp-server-auth-token-32chars-minimum';
  const child = await startMcpHttpProcess(port, {
    UNION_API_BASE_URL: 'http://127.0.0.1:9999',
    MCP_API_TOKEN: 'dummy-php-token',
    MCP_SERVER_AUTH_TOKEN: serverAuthToken,
  });

  try {
    // 1. Health check
    const healthRes = await fetch(`http://127.0.0.1:${port}/health`);
    assert.equal(healthRes.status, 200);
    const healthJson = await healthRes.json();
    assert.equal(healthJson.status, 'ok');

    // 2. Unauthorized /mcp request should be rejected
    const unauthRes = await fetch(`http://127.0.0.1:${port}/mcp`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ jsonrpc: '2.0', id: 1, method: 'initialize' }),
    });
    assert.equal(unauthRes.status, 401);

    // 2b. Wrong auth scheme should be rejected
    const wrongSchemeRes = await fetch(`http://127.0.0.1:${port}/mcp`, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        Authorization: `Basic ${serverAuthToken}`,
      },
      body: JSON.stringify({ jsonrpc: '2.0', id: 1, method: 'initialize' }),
    });
    assert.equal(wrongSchemeRes.status, 401);

    // 3. Authorized initialize
    const initRes = await fetch(`http://127.0.0.1:${port}/mcp`, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json, text/event-stream',
        Authorization: `Bearer ${serverAuthToken}`,
      },
      body: JSON.stringify({
        jsonrpc: '2.0',
        id: 1,
        method: 'initialize',
        params: {
          protocolVersion: '2025-03-26',
          capabilities: {},
          clientInfo: { name: 'test-client', version: '1.0.0' },
        },
      }),
    });
    assert.equal(initRes.status, 200);
    const sessionId = initRes.headers.get('mcp-session-id');
    assert.ok(sessionId, 'Expected mcp-session-id header');

    // 4. tools/list
    const toolsRes = await fetch(`http://127.0.0.1:${port}/mcp`, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json, text/event-stream',
        Authorization: `Bearer ${serverAuthToken}`,
        'mcp-session-id': sessionId,
      },
      body: JSON.stringify({
        jsonrpc: '2.0',
        id: 2,
        method: 'tools/list',
        params: {},
      }),
    });
    assert.equal(toolsRes.status, 200);
    const toolsText = await toolsRes.text();
    assert.match(toolsText, /get_certificate_types/);
    assert.match(toolsText, /submit_certificate_application/);
    assert.match(toolsText, /check_application_status/);
    assert.match(toolsText, /get_certificate_download_link/);
    assert.match(toolsText, /list_unions/);
    assert.match(toolsText, /resolve_union_from_address/);
    assert.match(toolsText, /submit_warish_application/);
    assert.match(toolsText, /get_application_details/);
    assert.match(toolsText, /list_applications_by_identifier/);
    assert.match(toolsText, /get_union_details/);
    assert.match(toolsText, /list_applications/);
    assert.match(toolsText, /get_dashboard_stats/);
    assert.match(toolsText, /review_application/);
    assert.match(toolsText, /list_birth_records/);
    assert.match(toolsText, /get_birth_record/);
    assert.match(toolsText, /get_birth_pdf_download_link/);
    assert.match(toolsText, /get_birth_office_address_options/);
    assert.match(toolsText, /create_birth_record/);
    assert.match(toolsText, /update_birth_record/);
    assert.match(toolsText, /delete_birth_record/);
  } finally {
    child.kill();
  }
});

test('HTTP server fails closed when MCP_SERVER_AUTH_TOKEN is missing', async () => {
  const env = { ...process.env, PORT: '3198', UNION_API_BASE_URL: 'http://127.0.0.1:9999', MCP_API_TOKEN: 'dummy-php-token' };
  delete env.MCP_SERVER_AUTH_TOKEN;
  const child = spawn(process.execPath, ['dist/index.js'], {
    env,
    stdio: ['ignore', 'pipe', 'pipe'],
  });

  const result = await waitForExit(child);
  assert.notEqual(result.code, 0);
  assert.match(result.stderr, /MCP_SERVER_AUTH_TOKEN is required/);
});

test('HTTP server fails closed when MCP_SERVER_AUTH_TOKEN is too short', async () => {
  const child = spawn(process.execPath, ['dist/index.js'], {
    env: {
      ...process.env,
      PORT: '3197',
      UNION_API_BASE_URL: 'http://127.0.0.1:9999',
      MCP_API_TOKEN: 'dummy-php-token',
      MCP_SERVER_AUTH_TOKEN: 'short-token',
    },
    stdio: ['ignore', 'pipe', 'pipe'],
  });

  const result = await waitForExit(child);
  assert.notEqual(result.code, 0);
  assert.match(result.stderr, /at least 32 characters/);
});

test('HTTP server fails closed when MCP_SERVER_AUTH_TOKEN is whitespace-only', async () => {
  const child = spawn(process.execPath, ['dist/index.js'], {
    env: {
      ...process.env,
      PORT: '3196',
      UNION_API_BASE_URL: 'http://127.0.0.1:9999',
      MCP_API_TOKEN: 'dummy-php-token',
      MCP_SERVER_AUTH_TOKEN: '                                ',
    },
    stdio: ['ignore', 'pipe', 'pipe'],
  });

  const result = await waitForExit(child);
  assert.notEqual(result.code, 0);
  assert.match(result.stderr, /MCP_SERVER_AUTH_TOKEN is required/);
});

