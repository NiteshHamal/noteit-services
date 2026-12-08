import { randomUUID } from 'node:crypto';
import { Inject, Injectable, Logger, type OnApplicationBootstrap } from '@nestjs/common';
import { isReminderDue, MessageTypes, type Envelope } from '../messaging/contracts.js';
import { describeError, MESSAGE_BROKER, PermanentFailure, type MessageBroker } from '../messaging/message-broker.js';
import { Queues } from '../messaging/messaging.module.js';
import type { DeliveryChannel } from './delivery-channel.js';
import type { NotificationStore } from './notification-store.js';
import { DELIVERY_CHANNEL, NOTIFICATION_STORE, NOTIFIER_OPTIONS } from './notifier.tokens.js';

export interface NotifierOptions {
  concurrency: number;
  /** Notifications older than this are deleted (0 = keep forever). */
  retentionDays: number;
}

/**
 * Consumes `reminder.due`, stores one notification per (user, reminder key) and pushes it to the delivery channel.
 * Storing first makes redelivery harmless: a duplicate insert is ignored and nothing is sent twice.
 */
@Injectable()
export class RemindersConsumer implements OnApplicationBootstrap {
  private readonly logger = new Logger(RemindersConsumer.name);

  constructor(
    @Inject(MESSAGE_BROKER) private readonly broker: MessageBroker,
    @Inject(NOTIFICATION_STORE) private readonly store: NotificationStore,
    @Inject(DELIVERY_CHANNEL) private readonly channel: DeliveryChannel,
    @Inject(NOTIFIER_OPTIONS) private readonly options: NotifierOptions,
  ) {}

  async onApplicationBootstrap(): Promise<void> {
    await this.broker.subscribe(Queues.reminders, (envelope) => this.handle(envelope), { concurrency: this.options.concurrency });
  }

  async handle(envelope: Envelope): Promise<void> {
    if (envelope.type !== MessageTypes.ReminderDue) {
      throw new PermanentFailure(`Unsupported message type "${envelope.type}"`);
    }

    if (!isReminderDue(envelope.data)) {
      throw new PermanentFailure(`Malformed reminder payload in message ${envelope.id}`);
    }

    const data = envelope.data;
    const record = await this.store.insert({
      id: randomUUID(),
      userId: data.userId,
      reminderKey: data.key,
      kind: data.kind,
      refId: data.refId,
      title: data.title,
      at: new Date(data.at),
      delivered: true,
      correlationId: envelope.correlationId,
    });

    if (!record) {
      this.logger.log(`Duplicate reminder ${data.key} for user ${data.userId} ignored [${envelope.correlationId}]`);

      return;
    }

    try {
      await this.channel.deliver(record);
      this.logger.log(`Reminder ${data.key} delivered for user ${data.userId} [${envelope.correlationId}]`);
    } catch (error) {
      // Delivery is best-effort: the notification is stored and shows on the dashboard regardless.
      await this.store.setDelivered(record.id, false);
      this.logger.error(`Delivering reminder ${data.key} failed: ${describeError(error)} [${envelope.correlationId}]`);
    }
  }
}
