import { CoreUnavailableError, type CoreClient, type CoreReminder } from '../core-client/core-client.js';
import { MessageTypes } from '../messaging/contracts.js';
import { InMemoryBroker } from '../messaging/in-memory.broker.js';
import { ReminderScheduler, type SchedulerOptions } from './reminder-scheduler.js';

const MINUTE = 60_000;

describe('ReminderScheduler', () => {
  let broker: InMemoryBroker;
  let remindersBetween: ReturnType<typeof vi.fn<CoreClient['remindersBetween']>>;
  let scheduler: ReminderScheduler;

  const options: SchedulerOptions = { autoStart: false, pollIntervalMs: MINUTE, leadMs: 15 * MINUTE, lookbackMs: 5 * MINUTE, maxWindowMs: 60 * MINUTE };
  const now = new Date('2026-12-08T09:00:00Z');
  const at = (iso: string) => new Date(iso);

  const reminder = (overrides: Partial<CoreReminder> = {}): CoreReminder => ({
    key: 'todo:7:2026-12-08T09:10:00Z',
    user_id: 1,
    kind: 'todo',
    ref_id: 7,
    title: 'Submit coursework',
    at: '2026-12-08T09:10:00+00:00',
    ...overrides,
  });

  beforeEach(() => {
    broker = new InMemoryBroker();
    remindersBetween = vi.fn<CoreClient['remindersBetween']>().mockResolvedValue([]);
    scheduler = new ReminderScheduler({ remindersBetween } as unknown as CoreClient, broker, options);
  });

  it('first asks for (now + lead − lookback, now + lead]', async () => {
    const result = await scheduler.tick(now);

    expect(remindersBetween).toHaveBeenCalledWith(at('2026-12-08T09:10:00Z'), at('2026-12-08T09:15:00Z'), expect.any(String));
    expect(result).toMatchObject({ published: 0, caughtUp: true });
  });

  it('publishes one reminder.due per item, sharing the poll correlation id', async () => {
    remindersBetween.mockResolvedValue([reminder(), reminder({ key: 'event:3:2026-12-08T09:14:00Z', kind: 'event', ref_id: 3, title: 'Stand-up', at: '2026-12-08T09:14:00Z' })]);

    await scheduler.tick(now);

    expect(broker.published).toHaveLength(2);
    const [first, second] = broker.published;
    expect(first).toMatchObject({
      queue: 'reminders',
      envelope: {
        type: MessageTypes.ReminderDue,
        data: { key: 'todo:7:2026-12-08T09:10:00Z', userId: 1, kind: 'todo', refId: 7, title: 'Submit coursework', at: '2026-12-08T09:10:00.000Z' },
      },
    });
    expect(second!.envelope.correlationId).toBe(first!.envelope.correlationId);
    expect(first!.envelope.correlationId).toBe(remindersBetween.mock.calls[0]![2]);
  });

  it('continues from where the last poll ended', async () => {
    await scheduler.tick(now);
    await scheduler.tick(new Date(now.getTime() + MINUTE));

    expect(remindersBetween.mock.calls[1]!.slice(0, 2)).toEqual([at('2026-12-08T09:15:00Z'), at('2026-12-08T09:16:00Z')]);
    expect(scheduler.status().cursor).toBe('2026-12-08T09:16:00.000Z');
  });

  it('does nothing when called again within the same instant', async () => {
    await scheduler.tick(now);

    await expect(scheduler.tick(now)).resolves.toBeNull();
    expect(remindersBetween).toHaveBeenCalledTimes(1);
  });

  it('keeps the cursor when core is down, so the window is retried', async () => {
    await scheduler.tick(now);
    remindersBetween.mockRejectedValueOnce(new CoreUnavailableError('down'));

    await expect(scheduler.tick(new Date(now.getTime() + MINUTE))).rejects.toThrow('down');
    expect(scheduler.status().cursor).toBe('2026-12-08T09:15:00.000Z');

    await scheduler.tick(new Date(now.getTime() + 2 * MINUTE));
    expect(remindersBetween.mock.calls[2]!.slice(0, 2)).toEqual([at('2026-12-08T09:15:00Z'), at('2026-12-08T09:17:00Z')]);
  });

  it('keeps the cursor when the broker is down', async () => {
    remindersBetween.mockResolvedValue([reminder()]);
    broker.setHealthy(false);

    await expect(scheduler.tick(now)).rejects.toThrow('Broker unavailable');
    expect(scheduler.status().cursor).toBeNull();
  });

  it('catches up on a long outage in capped windows', async () => {
    await scheduler.tick(now);
    const result = await scheduler.tick(new Date(now.getTime() + 3 * 60 * MINUTE));

    expect(result).toMatchObject({ from: at('2026-12-08T09:15:00Z'), to: at('2026-12-08T10:15:00Z'), caughtUp: false });
  });

  it('skips malformed items instead of poisoning the queue', async () => {
    remindersBetween.mockResolvedValue([reminder({ kind: 'note' as never }), reminder({ at: 'garbage' }), reminder()]);

    const result = await scheduler.tick(now);

    expect(result).toMatchObject({ published: 1, skipped: 2 });
    expect(broker.published).toHaveLength(1);
  });
});
