import { Inject, Injectable, Module, type OnApplicationShutdown } from '@nestjs/common';
import { env, envBool, envInt, optionalEnv } from '../common/env.js';
import { INTERNAL_TOKEN, InternalTokenGuard } from '../common/internal-token.guard.js';
import { MessagingModule } from '../messaging/messaging.module.js';
import { WebhookChannel } from './delivery-channel.js';
import { InMemoryNotificationStore } from './in-memory-notification.store.js';
import { MySqlNotificationStore } from './mysql-notification.store.js';
import type { NotificationStore } from './notification-store.js';
import { NotificationsController } from './notifications.controller.js';
import { DELIVERY_CHANNEL, NOTIFICATION_STORE, NOTIFIER_OPTIONS } from './notifier.tokens.js';
import { RemindersConsumer, type NotifierOptions } from './reminders.consumer.js';
import { RetentionJob } from './retention.js';

@Injectable()
class StoreLifecycle implements OnApplicationShutdown {
  constructor(@Inject(NOTIFICATION_STORE) private readonly store: NotificationStore) {}

  async onApplicationShutdown(): Promise<void> {
    await this.store.close();
  }
}

export async function createStore(): Promise<NotificationStore> {
  const driver = env('NOTIFIER_STORE', 'mysql');

  if (driver === 'memory') {
    return new InMemoryNotificationStore();
  }

  if (driver !== 'mysql') {
    throw new Error(`Unknown NOTIFIER_STORE "${driver}" (expected mysql or memory)`);
  }

  return MySqlNotificationStore.connect({
    host: env('NOTIFIER_DB_HOST', 'localhost'),
    port: envInt('NOTIFIER_DB_PORT', 3306),
    user: env('NOTIFIER_DB_USERNAME', 'notifier'),
    password: env('NOTIFIER_DB_PASSWORD'),
    database: env('NOTIFIER_DB_DATABASE', 'notifier'),
    sslCaPath: optionalEnv('NOTIFIER_DB_SSL_CA'),
    createDatabase: envBool('NOTIFIER_DB_CREATE', false),
    allowPublicKeyRetrieval: envBool('NOTIFIER_DB_ALLOW_PUBLIC_KEY_RETRIEVAL', false),
  });
}

@Module({
  imports: [MessagingModule],
  controllers: [NotificationsController],
  providers: [
    RemindersConsumer,
    RetentionJob,
    StoreLifecycle,
    InternalTokenGuard,
    { provide: NOTIFICATION_STORE, useFactory: createStore },
    { provide: DELIVERY_CHANNEL, useFactory: () => new WebhookChannel(optionalEnv('REMINDER_WEBHOOK_URL')) },
    { provide: INTERNAL_TOKEN, useFactory: () => optionalEnv('NOTEIT_INTERNAL_TOKEN') ?? '' },
    {
      provide: NOTIFIER_OPTIONS,
      useFactory: (): NotifierOptions => ({
        concurrency: envInt('NOTIFIER_CONCURRENCY', 5),
        retentionDays: envInt('NOTIFIER_RETENTION_DAYS', 30),
      }),
    },
  ],
})
export class NotifierModule {}
