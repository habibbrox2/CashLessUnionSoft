import 'dotenv/config';
import { randomUUID, timingSafeEqual } from 'node:crypto';
import express, { Request, Response, NextFunction } from 'express';
import { StreamableHTTPServerTransport } from '@modelcontextprotocol/sdk/server/streamableHttp.js';
import { StdioServerTransport } from '@modelcontextprotocol/sdk/server/stdio.js';
import { UnionApiClient } from './apiClient.js';
import { createUnionMcpServer } from './server.js';

const UNION_API_BASE_URL = process.env.UNION_API_BASE_URL || 'http://localhost';
const MCP_API_TOKEN = process.env.MCP_API_TOKEN || '';
const MCP_SERVER_AUTH_TOKEN = process.env.MCP_SERVER_AUTH_TOKEN?.trim() || '';
const PORT = Number(process.env.PORT || 3100);
const MIN_AUTH_TOKEN_LENGTH = 32;

const apiClient = new UnionApiClient(UNION_API_BASE_URL, MCP_API_TOKEN);

async function startStdio(): Promise<void> {
  const server = createUnionMcpServer(apiClient);
  const transport = new StdioServerTransport();
  await server.connect(transport);
  console.error('CashLessUnionSoft MCP Server running on stdio');
}

function authMiddleware(req: Request, res: Response, next: NextFunction): void {
  const header = req.headers.authorization || '';
  const match = header.match(/^\s*Bearer\s+(.+)\s*$/i);
  const providedToken = match?.[1]?.trim() || '';
  const expected = Buffer.from(MCP_SERVER_AUTH_TOKEN);
  const provided = Buffer.from(providedToken);

  const valid = provided.length === expected.length && timingSafeEqual(provided, expected);
  if (!valid) {
    res.status(401).json({
      jsonrpc: '2.0',
      error: { code: -32001, message: 'Unauthorized: Invalid or missing MCP server token.' },
      id: null,
    });
    return;
  }

  next();
}

async function startHttp(): Promise<void> {
  if (MCP_SERVER_AUTH_TOKEN.length < MIN_AUTH_TOKEN_LENGTH) {
    throw new Error(
      `MCP_SERVER_AUTH_TOKEN is required for HTTP mode and must contain at least ${MIN_AUTH_TOKEN_LENGTH} characters.`,
    );
  }

  const app = express();
  app.use(express.json({ limit: '1mb' }));

  const transports = new Map<string, StreamableHTTPServerTransport>();

  app.get('/health', (_req: Request, res: Response) => {
    res.json({ status: 'ok', service: 'cashless-union-mcp-server' });
  });

  app.post('/mcp', authMiddleware, async (req: Request, res: Response) => {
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

  app.get('/mcp', authMiddleware, async (req: Request, res: Response) => {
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

  app.delete('/mcp', authMiddleware, async (req: Request, res: Response) => {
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
