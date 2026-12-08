import { createServer, type IncomingMessage, type Server } from 'node:http';
import type { AddressInfo } from 'node:net';
import { CircuitBreaker } from '../common/circuit-breaker.js';
import { CoreClient, CoreRejectedError, CoreUnavailableError } from './core-client.js';

type Reply = { status: number; body?: unknown };

describe('CoreClient', () => {
  let server: Server;
  let baseUrl: string;
  let reply: Reply;
  let seen: IncomingMessage[];

  beforeAll(async () => {
    server = createServer((req, res) => {
      seen.push(req);
      res.writeHead(reply.status, { 'Content-Type': 'application/json' });
      res.end(typeof reply.body === 'string' ? reply.body : JSON.stringify(reply.body ?? {}));
    });
    await new Promise<void>((resolve) => server.listen(0, '127.0.0.1', resolve));
    baseUrl = `http://127.0.0.1:${(server.address() as AddressInfo).port}/`;
  });

  afterAll(async () => {
    await new Promise((resolve) => server.close(resolve));
  });

  beforeEach(() => {
    seen = [];
    reply = { status: 200, body: { data: [] } };
  });

  const client = (breaker?: CircuitBreaker) => new CoreClient({ baseUrl, token: 'secret', timeoutMs: 2000 }, breaker);
  const from = new Date('2026-12-08T09:00:00Z');
  const to = new Date('2026-12-08T09:15:00Z');

  it('sends the window, the bearer token and the correlation id', async () => {
    const reminder = { key: 'todo:1:2026-12-08T09:10:00Z', user_id: 1, kind: 'todo', ref_id: 1, title: 'Pay rent', at: '2026-12-08T09:10:00+00:00' };
    reply = { status: 200, body: { data: [reminder] } };

    await expect(client().remindersBetween(from, to, 'corr-1')).resolves.toEqual([reminder]);

    const url = new URL(seen[0]!.url!, baseUrl);
    expect(url.pathname).toBe('/api/internal/v1/reminders');
    expect(url.searchParams.get('from')).toBe('2026-12-08T09:00:00.000Z');
    expect(url.searchParams.get('to')).toBe('2026-12-08T09:15:00.000Z');
    expect(seen[0]!.headers.authorization).toBe('Bearer secret');
    expect(seen[0]!.headers['x-request-id']).toBe('corr-1');
  });

  it('maps 4xx to CoreRejectedError and 5xx to CoreUnavailableError', async () => {
    reply = { status: 422, body: { message: 'bad window' } };
    await expect(client().remindersBetween(from, to, 'c')).rejects.toBeInstanceOf(CoreRejectedError);

    reply = { status: 503 };
    await expect(client().remindersBetween(from, to, 'c')).rejects.toBeInstanceOf(CoreUnavailableError);

    reply = { status: 200, body: 'not json' };
    await expect(client().remindersBetween(from, to, 'c')).rejects.toBeInstanceOf(CoreUnavailableError);
  });

  it('opens the circuit after repeated failures and stops calling core', async () => {
    const core = client(new CircuitBreaker({ failureThreshold: 2, resetTimeoutMs: 60_000 }));
    reply = { status: 500 };

    await expect(core.remindersBetween(from, to, 'c')).rejects.toThrow('HTTP 500');
    await expect(core.remindersBetween(from, to, 'c')).rejects.toThrow('HTTP 500');
    expect(core.circuitState).toBe('open');

    await expect(core.remindersBetween(from, to, 'c')).rejects.toThrow('Circuit open');
    expect(seen).toHaveLength(2);
  });

  it('treats an unreachable core as unavailable', async () => {
    const offline = new CoreClient({ baseUrl: 'http://127.0.0.1:1', token: 't', timeoutMs: 500 });

    await expect(offline.remindersBetween(from, to, 'c')).rejects.toBeInstanceOf(CoreUnavailableError);
  });
});
