import { createEnvelope, MessageTypes, type ReminderDue } from '../messaging/contracts.js';
import { InMemoryBroker } from '../messaging/in-memory.broker.js';
import { PermanentFailure } from '../messaging/message-broker.js';
import type { DeliveryChannel } from './delivery-channel.js';
import { InMemoryNotificationStore } from './in-memory-notification.store.js';
import { RemindersConsumer } from './reminders.consumer.js';
import { RetentionJob } from './retention.js';
import type { Mock } from 'vitest';

const reminder = (overrides: Partial<ReminderDue> = {}): ReminderDue => ({
  key: 'todo:7:2026-12-08T09:10:00Z',
  userId: 1,
  kind: 'todo',
  refId: 7,
  title: 'Submit coursework',
  at: '2026-12-08T09:10:00.000Z',
  ...overrides,
});

describe('RemindersConsumer', () => {
  let store: InMemoryNotificationStore;
  let deliver: Mock<DeliveryChannel['deliver']>;
  let consumer: RemindersConsumer;

  beforeEach(() => {
    store = new InMemoryNotificationStore();
    deliver = vi.fn<DeliveryChannel['deliver']>().mockResolvedValue(undefined);
    consumer = new RemindersConsumer(new InMemoryBroker(), store, { deliver }, { concurrency: 1, retentionDays: 30 });
  });

  const handle = (data: unknown, type: string = MessageTypes.ReminderDue) => consumer.handle(createEnvelope(type, data, 'corr'));

  it('stores and delivers a new reminder', async () => {
    await handle(reminder());

    expect(store.notifications).toHaveLength(1);
    expect(store.notifications[0]).toMatchObject({ userId: 1, reminderKey: 'todo:7:2026-12-08T09:10:00Z', kind: 'todo', refId: 7, delivered: true, correlationId: 'corr' });
    expect(store.notifications[0]!.at.toISOString()).toBe('2026-12-08T09:10:00.000Z');
    expect(deliver).toHaveBeenCalledTimes(1);
  });

  it('ignores redelivered duplicates', async () => {
    await handle(reminder());
    await handle(reminder());

    expect(store.notifications).toHaveLength(1);
    expect(deliver).toHaveBeenCalledTimes(1);
  });

  it('treats the same reminder for different users as different notifications', async () => {
    await handle(reminder());
    await handle(reminder({ userId: 2 }));

    expect(store.notifications).toHaveLength(2);
  });

  it('keeps the notification but marks it undelivered when the channel fails', async () => {
    deliver.mockRejectedValue(new Error('webhook down'));

    await expect(handle(reminder())).resolves.toBeUndefined();
    expect(store.notifications[0]!.delivered).toBe(false);
  });

  it('dead-letters malformed payloads and unknown message types', async () => {
    await expect(handle(reminder({ kind: 'note' as never }))).rejects.toBeInstanceOf(PermanentFailure);
    await expect(handle({}, 'other.type')).rejects.toBeInstanceOf(PermanentFailure);
    expect(store.notifications).toHaveLength(0);
  });

  it('lets a store outage bubble up so the broker retries', async () => {
    vi.spyOn(store, 'insert').mockRejectedValueOnce(new Error('db down'));

    await expect(handle(reminder())).rejects.toThrow('db down');
    expect(deliver).not.toHaveBeenCalled();
  });

  it('is driven end to end by the broker', async () => {
    const broker = new InMemoryBroker();
    const wired = new RemindersConsumer(broker, store, { deliver }, { concurrency: 1, retentionDays: 30 });
    await wired.onApplicationBootstrap();

    await broker.publish('reminders', createEnvelope(MessageTypes.ReminderDue, reminder(), 'c'));
    await broker.publish('reminders', createEnvelope(MessageTypes.ReminderDue, { bad: true }, 'c'));
    await broker.drain();

    expect(store.notifications).toHaveLength(1);
    expect(broker.deadLettered).toHaveLength(1);
  });
});

describe('RetentionJob', () => {
  it('prunes notifications older than the retention period', async () => {
    let clock = new Date('2026-11-01T00:00:00Z');
    const store = new InMemoryNotificationStore(() => clock);
    const base = { userId: 1, kind: 'todo' as const, refId: 1, title: 't', at: clock, delivered: true, correlationId: null };

    await store.insert({ ...base, id: 'old', reminderKey: 'a' });
    clock = new Date('2026-12-07T00:00:00Z');
    await store.insert({ ...base, id: 'new', reminderKey: 'b' });

    const removed = await new RetentionJob(store, { concurrency: 1, retentionDays: 30 }).run(new Date('2026-12-08T00:00:00Z'));

    expect(removed).toBe(1);
    expect(store.notifications.map((n) => n.id)).toEqual(['new']);
  });
});
