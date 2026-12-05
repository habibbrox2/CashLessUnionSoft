import 'dotenv/config';
import { createHash, randomUUID, timingSafeEqual } from 'node:crypto';
import express, { Request, Response, NextFunction } from 'express';
import { StreamableHTTPServerTransport } from '@modelcontextprotocol/sdk/server/streamableHttp.js';
import { StdioServerTransport } from '@modelcontextprotocol/sdk/server/stdio.js';
import { UnionApiClient } from './apiClient.js';
import { createUnionMcpServer } from './server.js';

const UNION_API_BASE_URL = process.env.UNION_API_BASE_URL || 'http://localhost';
const MCP_API_TOKEN = process.env.MCP_API_TOKEN || '';
const MCP_SERVER_AUTH_TOKEN = (process.env.MCP_SERVER_AUTH_TOKEN || '').trim();
const PORT = Number(process.env.PORT || 3100);
const MIN_MCP_SERVER_AUTH_TOKEN_LENGTH = 32;
const MAX_JSON_BODY_BYTES = '1mb';

const apiClient = new UnionApiClient(UNION_API_BASE_URL, MCP_API_TOKEN);

async function startStdio(): Promise<void> {
  const server = createUnionMcpServer(apiClient);
  const transport = new StdioServerTransport();
  await server.connect(transport);
  console.error('CashLessUnionSoft MCP Server running on stdio');
}

function tokensMatch(provided: string, expected: string): boolean {
  const providedDigest = createHash('sha256').update(provided).digest();
  const expectedDigest = createHash('sha256').update(expected).digest();
  return timingSafeEqual(providedDigest, expectedDigest);
}

function authMiddleware(req: Request, res: Response, next: NextFunction): void {
  if (!MCP_SERVER_AUTH_TOKEN) {
    res.status(401).json({
      jsonrpc: '2.0',
      error: { code: -32001, message: 'Unauthorized: MCP server authentication is not configured.' },
      id: null,
    });
    return;
  }

  const header = req.headers.authorization || '';
  const match = header.match(/^\s*Bearer\s+(.+)\s*$/i);
  const provided = match?.[1]?.trim() ?? '';

  if (!provided || !tokensMatch(provided, MCP_SERVER_AUTH_TOKEN)) {
    res.status(401).json({
      jsonrpc: '2.0',
      error: { code: -32001, message: 'Unauthorized: Invalid or missing MCP server token.' },
      id: null,
    });
    return;
  }

  next();
}

function assertStrongMcpServerAuthToken(): void {
  if (!MCP_SERVER_AUTH_TOKEN) {
    throw new Error(
      `MCP_SERVER_AUTH_TOKEN is required for HTTP mode and must be at least ${MIN_MCP_SERVER_AUTH_TOKEN_LENGTH} characters.`
    );
  }
  if (MCP_SERVER_AUTH_TOKEN.length < MIN_MCP_SERVER_AUTH_TOKEN_LENGTH) {
    throw new Error(`MCP_SERVER_AUTH_TOKEN must be at least ${MIN_MCP_SERVER_AUTH_TOKEN_LENGTH} characters.`);
  }
}

async function startHttp(): Promise<void> {
  assertStrongMcpServerAuthToken();

  const app = express();
  app.use(express.json({ limit: MAX_JSON_BODY_BYTES }));

  const transports = new Map<string, StreamableHTTPServerTransport>();

  app.get('/health', (_req: Request, res: Response) => {
    res.json({ status: 'ok', service: 'cashless-union-mcp-server' });
  });

  app.use('/mcp', authMiddleware);

  app.post('/mcp', async (req: Request, res: Response) => {
    const sessionId = req.headers['mcp-session-id'] as string | undefined;
    let transport: StreamableHTTPServerTransport | undefined;

    if (sessionId && transports.has(sessionId)) {
      transport = transports.get(sessionId);
    } else if (!sessionId) {
      transport = new StreamableHTTPServerTransport({
        sessionIdGenerator: () => randomUUID(),
        onsessioninitialized: (id) => {
          transports.set(id, transport!);
        },
      });

      transport.onclose = () => {
        if (transport?.sessionId) {
          transports.delete(transport.sessionId);
        }
      };

      const server = createUnionMcpServer(apiClient);
      await server.connect(transport);
    } else {
      res.status(404).json({
        jsonrpc: '2.0',
        error: { code: -32000, message: 'Session not found' },
        id: null,
      });
      return;
    }

    await transport!.handleRequest(req, res, req.body);
  });

  app.get('/mcp', async (req: Request, res: Response) => {
    const sessionId = req.headers['mcp-session-id'] as string | undefined;
    const transport = sessionId ? transports.get(sessionId) : undefined;
    if (!transport) {
      res.status(400).json({
        jsonrpc: '2.0',
        error: { code: -32000, message: 'Invalid or missing mcp-session-id' },
        id: null,
      });
      return;
    }
    await transport.handleRequest(req, res);
  });

  app.delete('/mcp', async (req: Request, res: Response) => {
    const sessionId = req.headers['mcp-session-id'] as string | undefined;
    const transport = sessionId ? transports.get(sessionId) : undefined;
    if (!transport) {
      res.status(404).json({
        jsonrpc: '2.0',
        error: { code: -32000, message: 'Session not found' },
        id: null,
      });
      return;
    }
    await transport.handleRequest(req, res);
  });

  app.listen(PORT, () => {
    console.log(`CashLessUnionSoft Remote MCP Server listening on http://localhost:${PORT}/mcp`);
  });
}

if (process.argv.includes('--stdio')) {
  startStdio().catch((err) => {
    console.error('Fatal stdio error:', err);
    process.exit(1);
  });
} else {
  startHttp().catch((err) => {
    console.error('Fatal HTTP error:', err);
    process.exit(1);
  });
}
