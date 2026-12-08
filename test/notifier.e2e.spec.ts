import 'reflect-metadata';
import type { INestApplication } from '@nestjs/common';
import { Test } from '@nestjs/testing';
import request from 'supertest';
import { correlationMiddleware } from '../src/common/correlation.js';
import { INTERNAL_TOKEN } from '../src/common/internal-token.guard.js';
import { createEnvelope, MessageTypes } from '../src/messaging/contracts.js';
import { InMemoryBroker } from '../src/messaging/in-memory.broker.js';
import { MESSAGE_BROKER } from '../src/messaging/message-broker.js';
import { InMemoryNotificationStore } from '../src/notifier/in-memory-notification.store.js';
import { NotifierModule } from '../src/notifier/notifier.module.js';
import { DELIVERY_CHANNEL, NOTIFICATION_STORE } from '../src/notifier/notifier.tokens.js';

const TOKEN = 'internal-test-token';

describe('Notifier API (e2e)', () => {
  let app: INestApplication;
  let broker: InMemoryBroker;
  let store: InMemoryNotificationStore;

  const boot = async (token = TOKEN) => {
    broker = new InMemoryBroker();
    let tick = Date.parse('2026-12-08T09:00:00Z');
    store = new InMemoryNotificationStore(() => new Date((tick += 1000)));

    const moduleRef = await Test.createTestingModule({ imports: [NotifierModule] })
      .overrideProvider(MESSAGE_BROKER)
      .useValue(broker)
      .overrideProvider(NOTIFICATION_STORE)
      .useValue(store)
      .overrideProvider(DELIVERY_CHANNEL)
      .useValue({ deliver: async () => undefined })
      .overrideProvider(INTERNAL_TOKEN)
      .useValue(token)
      .compile();

    app = moduleRef.createNestApplication({ logger: false });
    app.use(correlationMiddleware);
    await app.init();
  };

  afterEach(async () => {
    await app?.close();
  });

  const publish = async (key: string, userId: number, title: string) => {
    await broker.publish(
      'reminders',
      createEnvelope(MessageTypes.ReminderDue, { key, userId, kind: 'todo', refId: 1, title, at: '2026-12-08T09:15:00Z' }, 'req-1'),
    );
    await broker.drain();
  };

  const feed = (query: string, token = TOKEN) =>
    request(app.getHttpServer()).get(`/notifications${query}`).set('Authorization', `Bearer ${token}`).set('X-Request-ID', 'req-9');

  it('consumes reminders and serves each user only their own feed, newest first', async () => {
    await boot();
    await publish('todo:1:a', 1, 'First');
    await publish('todo:2:b', 1, 'Second');
    await publish('todo:3:c', 2, 'Someone else');

    const response = await feed('?user_id=1').expect(200);

    expect(response.headers['x-request-id']).toBe('req-9');
    expect(response.body.data.map((n: { title: string }) => n.title)).toEqual(['Second', 'First']);
    expect(response.body.data[0]).toEqual({
      id: expect.any(String),
      kind: 'todo',
      ref_id: 1,
      title: 'Second',
      at: '2026-12-08T09:15:00.000Z',
      created_at: expect.stringMatching(/Z$/),
    });

    const limited = await feed('?user_id=1&limit=1').expect(200);
    expect(limited.body.data).toHaveLength(1);
  });

  it('requires the internal token', async () => {
    await boot();

    await request(app.getHttpServer()).get('/notifications?user_id=1').expect(401);
    await feed('?user_id=1', 'wrong-token').expect(401);
  });

  it('is switched off (404) when no internal token is configured', async () => {
    await boot(''); // what an empty NOTEIT_INTERNAL_TOKEN looks like

    await feed('?user_id=1').expect(404);
  });

  it('validates user_id', async () => {
    await boot();

    await feed('').expect(400);
    await feed('?user_id=abc').expect(400);
    await feed('?user_id=0').expect(400);
  });

  it('reports readiness from the store and the broker', async () => {
    await boot();

    await request(app.getHttpServer()).get('/health').expect(200, { status: 'ok' });
    await request(app.getHttpServer()).get('/health/ready').expect(200);

    broker.setHealthy(false);
    const degraded = await request(app.getHttpServer()).get('/health/ready').expect(503);
    expect(degraded.body).toMatchObject({ status: 'degraded', checks: { database: { status: 'ok' }, broker: { status: 'fail' } } });
  });
});
