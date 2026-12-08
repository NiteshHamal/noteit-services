import { randomUUID } from 'node:crypto';

/**
 * Asynchronous message contracts shared by the services. They carry a version so producers
 * and consumers can be deployed independently.
 *
 *   core ◀──GET /api/internal/v1/reminders── scheduler ──reminder.due──▶ [reminders queue] ──▶ notifier
 */
export interface Envelope<T = unknown> {
  id: string;
  type: string;
  version: number;
  occurredAt: string;
  correlationId: string;
  data: T;
}

export const MessageTypes = {
  ReminderDue: 'reminder.due',
} as const;

export type ReminderKind = 'todo' | 'event';

/** A to-do falling due or an event starting. `key` is stable per item and time ("todo:12:2026-12-08T09:00:00Z"). */
export interface ReminderDue {
  key: string;
  userId: number;
  kind: ReminderKind;
  refId: number;
  title: string;
  /** When the to-do is due / the event starts (ISO 8601, UTC). */
  at: string;
}

export function createEnvelope<T>(type: string, data: T, correlationId: string): Envelope<T> {
  return {
    id: randomUUID(),
    type,
    version: 1,
    occurredAt: new Date().toISOString(),
    correlationId,
    data,
  };
}

export function isEnvelope(value: unknown): value is Envelope {
  const candidate = value as Partial<Envelope> | null;

  return (
    typeof candidate === 'object' &&
    candidate !== null &&
    typeof candidate.id === 'string' &&
    typeof candidate.type === 'string' &&
    typeof candidate.correlationId === 'string' &&
    typeof candidate.data === 'object' &&
    candidate.data !== null
  );
}

/** Narrowing check used by the notifier before it trusts a payload. */
export function isReminderDue(value: unknown): value is ReminderDue {
  const data = value as Partial<ReminderDue> | null;

  return (
    typeof data === 'object' &&
    data !== null &&
    typeof data.key === 'string' &&
    data.key.length > 0 &&
    data.key.length <= 191 &&
    Number.isInteger(data.userId) &&
    (data.userId as number) > 0 &&
    (data.kind === 'todo' || data.kind === 'event') &&
    Number.isInteger(data.refId) &&
    typeof data.title === 'string' &&
    typeof data.at === 'string' &&
    !Number.isNaN(Date.parse(data.at))
  );
}
