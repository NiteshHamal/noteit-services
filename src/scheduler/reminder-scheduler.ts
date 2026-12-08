import { randomUUID } from 'node:crypto';
import { Inject, Injectable, Logger, type OnApplicationBootstrap, type OnApplicationShutdown } from '@nestjs/common';
import { CORE_CLIENT, type CoreClient, type CoreReminder } from '../core-client/core-client.js';
import { createEnvelope, isReminderDue, MessageTypes, type ReminderDue } from '../messaging/contracts.js';
import { describeError, MESSAGE_BROKER, type MessageBroker } from '../messaging/message-broker.js';
import { Queues } from '../messaging/messaging.module.js';
import { SCHEDULER_OPTIONS } from './scheduler.tokens.js';

export interface SchedulerOptions {
  /** Start polling on boot (tests switch this off and call tick() themselves). */
  autoStart: boolean;
  /** How often core is polled. */
  pollIntervalMs: number;
  /** How long before a to-do is due / an event starts the reminder is sent. */
  leadMs: number;
  /** On start-up, also look this far back so a restart does not skip reminders. */
  lookbackMs: number;
  /** Largest window asked for in one call (core refuses more than 24 h). */
  maxWindowMs: number;
}

export interface TickResult {
  from: Date;
  to: Date;
  published: number;
  skipped: number;
  /** False when the window was capped and there is still a backlog to fetch. */
  caughtUp: boolean;
}

export interface SchedulerStatus {
  cursor: string | null;
  lastSuccessAt: string | null;
  lastError: string | null;
  published: number;
}

/**
 * Turns core's calendar into `reminder.due` messages.
 *
 * Every poll asks core for what falls due in (cursor, now + lead] and publishes one message per item,
 * then moves the cursor. If core or the broker fails, the cursor stays put and the same window is
 * asked for again next time. Items on a window edge can be published twice; that is fine because
 * the notifier de-duplicates on (user, reminder key).
 */
@Injectable()
export class ReminderScheduler implements OnApplicationBootstrap, OnApplicationShutdown {
  private readonly logger = new Logger(ReminderScheduler.name);
  private cursor: Date | null = null;
  private timer?: NodeJS.Timeout;
  private running?: Promise<void>;
  private stopped = false;
  private lastSuccessAt: Date | null = null;
  private lastError: string | null = null;
  private publishedTotal = 0;

  constructor(
    @Inject(CORE_CLIENT) private readonly core: CoreClient,
    @Inject(MESSAGE_BROKER) private readonly broker: MessageBroker,
    @Inject(SCHEDULER_OPTIONS) private readonly options: SchedulerOptions,
  ) {}

  onApplicationBootstrap(): void {
    if (this.options.autoStart) {
      this.logger.log(
        `Polling core every ${this.options.pollIntervalMs / 1000}s, reminding ${this.options.leadMs / 60_000} min ahead`,
      );
      this.schedule(0);
    }
  }

  async onApplicationShutdown(): Promise<void> {
    this.stopped = true;
    clearTimeout(this.timer);
    await this.running;
  }

  status(): SchedulerStatus {
    return {
      cursor: this.cursor?.toISOString() ?? null,
      lastSuccessAt: this.lastSuccessAt?.toISOString() ?? null,
      lastError: this.lastError,
      published: this.publishedTotal,
    };
  }

  /** One poll. Throws if core or the broker fails (the cursor is then left where it was). */
  async tick(now: Date = new Date()): Promise<TickResult | null> {
    const horizon = new Date(now.getTime() + this.options.leadMs);
    const from = this.cursor ?? new Date(horizon.getTime() - this.options.lookbackMs);

    if (horizon <= from) {
      return null;
    }

    const to = new Date(Math.min(horizon.getTime(), from.getTime() + this.options.maxWindowMs));
    const correlationId = randomUUID();
    const reminders = await this.core.remindersBetween(from, to, correlationId);

    let published = 0;
    let skipped = 0;

    for (const reminder of reminders) {
      const data = toReminderDue(reminder);

      if (!isReminderDue(data)) {
        skipped++;
        this.logger.warn(`Skipping malformed reminder from core: ${JSON.stringify(reminder).slice(0, 200)} [${correlationId}]`);
        continue;
      }

      await this.broker.publish(Queues.reminders, createEnvelope(MessageTypes.ReminderDue, data, correlationId));
      published++;
    }

    this.cursor = to;
    this.publishedTotal += published;

    if (published > 0) {
      this.logger.log(`Published ${published} reminder(s) for ${from.toISOString()} – ${to.toISOString()} [${correlationId}]`);
    }

    return { from, to, published, skipped, caughtUp: to.getTime() === horizon.getTime() };
  }

  private schedule(delayMs: number): void {
    if (this.stopped) {
      return;
    }

    this.timer = setTimeout(() => {
      this.running = this.runOnce().finally(() => (this.running = undefined));
    }, delayMs);
  }

  private async runOnce(): Promise<void> {
    let next = this.options.pollIntervalMs;

    try {
      const result = await this.tick();
      this.lastSuccessAt = new Date();
      this.lastError = null;

      if (result && !result.caughtUp) {
        next = 250; // still catching up on a backlog: fetch the next window straight away
      }
    } catch (error) {
      this.lastError = describeError(error);
      this.logger.warn(`Poll failed, will retry: ${this.lastError}`);
    }

    this.schedule(next);
  }
}

function toReminderDue(reminder: CoreReminder): ReminderDue {
  const at = new Date(reminder?.at);

  return {
    key: reminder?.key,
    userId: reminder?.user_id,
    kind: reminder?.kind,
    refId: reminder?.ref_id,
    title: reminder?.title,
    at: Number.isNaN(at.getTime()) ? String(reminder?.at) : at.toISOString(),
  };
}
