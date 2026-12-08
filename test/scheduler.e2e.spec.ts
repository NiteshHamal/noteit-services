import 'reflect-metadata';
import type { INestApplication } from '@nestjs/common';
import { Test } from '@nestjs/testing';
import request from 'supertest';
import { CircuitBreaker } from '../src/common/circuit-breaker.js';
import { CORE_CLIENT, CoreClient } from '../src/core-client/core-client.js';
import { InMemoryBroker } from '../src/messaging/in-memory.broker.js';
import { MESSAGE_BROKER } from '../src/messaging/message-broker.js';
import { ReminderScheduler } from '../src/scheduler/reminder-scheduler.js';
import { SchedulerModule } from '../src/scheduler/scheduler.module.js';
import { SCHEDULER_OPTIONS } from '../src/scheduler/scheduler.tokens.js';

describe('Scheduler (e2e)', () => {
  let app: INestApplication;
  let broker: InMemoryBroker;
  let core: CoreClient;

  beforeEach(async () => {
    broker = new InMemoryBroker();
    // Nothing listens on port 1, so every call fails and the circuit opens after one failure.
    core = new CoreClient({ baseUrl: 'http://127.0.0.1:1', token: 't', timeoutMs: 500 }, new CircuitBreaker({ failureThreshold: 1, resetTimeoutMs: 60_000 }));

    const moduleRef = await Test.createTestingModule({ imports: [SchedulerModule] })
      .overrideProvider(MESSAGE_BROKER)
      .useValue(broker)
      .overrideProvider(CORE_CLIENT)
      .useValue(core)
      .overrideProvider(SCHEDULER_OPTIONS)
      .useValue({ autoStart: false, pollIntervalMs: 60_000, leadMs: 900_000, lookbackMs: 300_000, maxWindowMs: 3_600_000 })
      .compile();

    app = moduleRef.createNestApplication({ logger: false });
    await app.init();
  });

  afterEach(async () => {
    await app.close();
  });

  it('is ready while the broker and core are reachable', async () => {
    const response = await request(app.getHttpServer()).get('/health/ready').expect(200);

    expect(response.body).toMatchObject({ status: 'ok', checks: { broker: { driver: 'memory', status: 'ok' }, core: { circuit: 'closed' } } });
  });

  it('reports degraded once the core circuit opens, but stays live', async () => {
    await expect(app.get(ReminderScheduler).tick()).rejects.toThrow();

    const response = await request(app.getHttpServer()).get('/health/ready').expect(503);
    expect(response.body).toMatchObject({ status: 'degraded', checks: { core: { status: 'fail', circuit: 'open' } }, scheduler: { cursor: null } });

    await request(app.getHttpServer()).get('/health').expect(200);
  });
});
