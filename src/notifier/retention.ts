import { Inject, Injectable, Logger, type OnApplicationBootstrap, type OnApplicationShutdown } from '@nestjs/common';
import { describeError } from '../messaging/message-broker.js';
import type { NotificationStore } from './notification-store.js';
import { NOTIFICATION_STORE, NOTIFIER_OPTIONS } from './notifier.tokens.js';
import type { NotifierOptions } from './reminders.consumer.js';

const HOUR = 60 * 60_000;
const DAY = 24 * HOUR;

/** Deletes old notifications once an hour, so the feed database does not grow forever. */
@Injectable()
export class RetentionJob implements OnApplicationBootstrap, OnApplicationShutdown {
  private readonly logger = new Logger(RetentionJob.name);
  private timer?: NodeJS.Timeout;

  constructor(
    @Inject(NOTIFICATION_STORE) private readonly store: NotificationStore,
    @Inject(NOTIFIER_OPTIONS) private readonly options: NotifierOptions,
  ) {}

  onApplicationBootstrap(): void {
    if (this.options.retentionDays > 0) {
      this.timer = setInterval(() => void this.run(), HOUR);
      this.timer.unref();
    }
  }

  onApplicationShutdown(): void {
    clearInterval(this.timer);
  }

  async run(now: Date = new Date()): Promise<number> {
    try {
      const removed = await this.store.prune(new Date(now.getTime() - this.options.retentionDays * DAY));

      if (removed > 0) {
        this.logger.log(`Pruned ${removed} notification(s) older than ${this.options.retentionDays} days`);
      }

      return removed;
    } catch (error) {
      this.logger.warn(`Pruning failed: ${describeError(error)}`);

      return 0;
    }
  }
}
