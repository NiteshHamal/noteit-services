import { Logger } from '@nestjs/common';
import { presentNotification, type NotificationRecord } from './notification-store.js';

/** Where a new notification is pushed, besides the feed that the dashboard reads. */
export interface DeliveryChannel {
  deliver(notification: NotificationRecord): Promise<void>;
}

/**
 * Posts each new reminder to an incoming webhook (Microsoft Teams workflow, Slack, Discord, ntfy …).
 * One shared channel: meant for demos and operations, not per-user delivery.
 * When no URL is configured the reminder is only logged; the dashboard feed works either way.
 */
export class WebhookChannel implements DeliveryChannel {
  private readonly logger = new Logger(WebhookChannel.name);

  constructor(
    private readonly url: string | undefined,
    private readonly timeoutMs = 5000,
  ) {}

  async deliver(notification: NotificationRecord): Promise<void> {
    const presented = presentNotification(notification);
    const what = notification.kind === 'event' ? 'starts' : 'is due';
    const text = `⏰ "${notification.title}" ${what} at ${presented.at} (user ${notification.userId})`;

    if (!this.url) {
      this.logger.log(`[no webhook configured] ${text}`);

      return;
    }

    const response = await fetch(this.url, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ text, content: text, notification: { ...presented, user_id: notification.userId } }),
      signal: AbortSignal.timeout(this.timeoutMs),
    });

    if (!response.ok) {
      throw new Error(`Webhook responded with HTTP ${response.status}`);
    }
  }
}
