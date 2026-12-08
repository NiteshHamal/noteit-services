import { createEnvelope, isReminderDue, type ReminderDue } from './contracts.js';
import { InMemoryBroker } from './in-memory.broker.js';
import { decodeEnvelope, PermanentFailure, retryDelayMs } from './message-broker.js';

describe('message envelopes', () => {
  it('round-trip through Buffer, string and object bodies', () => {
    const envelope = createEnvelope('reminder.due', { key: 'todo:1:2026-12-08T09:00:00Z' }, 'corr');

    expect(envelope).toMatchObject({ type: 'reminder.due', version: 1, correlationId: 'corr' });
    expect(decodeEnvelope(Buffer.from(JSON.stringify(envelope)))).toEqual(envelope);
    expect(decodeEnvelope(JSON.stringify(envelope))).toEqual(envelope);
    expect(decodeEnvelope(envelope)).toEqual(envelope);
  });

  it('treats malformed bodies as permanent failures', () => {
    expect(() => decodeEnvelope('{not json')).toThrow(PermanentFailure);
    expect(() => decodeEnvelope({ hello: 'world' })).toThrow(PermanentFailure);
  });

  it('backs off exponentially with a cap', () => {
    expect([1, 2, 3, 10].map(retryDelayMs)).toEqual([1000, 2000, 4000, 30_000]);
  });
});

describe('isReminderDue', () => {
  const valid: ReminderDue = { key: 'event:3:2026-12-08T09:00:00Z', userId: 1, kind: 'event', refId: 3, title: 'Stand-up', at: '2026-12-08T09:00:00Z' };

  it('accepts a well-formed payload', () => {
    expect(isReminderDue(valid)).toBe(true);
  });

  it.each([
    ['unknown kind', { ...valid, kind: 'note' }],
    ['missing user', { ...valid, userId: undefined }],
    ['non-integer user', { ...valid, userId: '1' }],
    ['bad date', { ...valid, at: 'tomorrow-ish' }],
    ['empty key', { ...valid, key: '' }],
    ['over-long key', { ...valid, key: 'x'.repeat(192) }],
  ])('rejects %s', (_label, payload) => {
    expect(isReminderDue(payload)).toBe(false);
  });
});

describe('InMemoryBroker', () => {
  it('dead-letters after max deliveries and on permanent failures', async () => {
    const broker = new InMemoryBroker(3);
    const handler = vi.fn().mockRejectedValue(new Error('transient'));
    await broker.subscribe('q', handler);

    await broker.publish('q', createEnvelope('t', {}, 'c1'));
    await broker.drain();

    expect(handler).toHaveBeenCalledTimes(3);
    expect(broker.deadLettered[0]!.reason).toBe('max deliveries exceeded');

    handler.mockReset().mockRejectedValue(new PermanentFailure('bad'));
    await broker.publish('q', createEnvelope('t', {}, 'c2'));
    await broker.drain();

    expect(handler).toHaveBeenCalledTimes(1);
    expect(broker.deadLettered[1]!.reason).toBe('bad');
  });

  it('refuses to publish while unhealthy', async () => {
    const broker = new InMemoryBroker();
    broker.setHealthy(false);

    await expect(broker.publish('q', createEnvelope('t', {}, 'c'))).rejects.toThrow('Broker unavailable');
  });
});
