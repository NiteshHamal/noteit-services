import { BadRequestException, Controller, Get, HttpException, HttpStatus, Inject, Query, UseGuards } from '@nestjs/common';
import { InternalTokenGuard } from '../common/internal-token.guard.js';
import { MESSAGE_BROKER, type MessageBroker } from '../messaging/message-broker.js';
import { presentNotification, type NotificationStore } from './notification-store.js';
import { NOTIFICATION_STORE } from './notifier.tokens.js';

@Controller()
export class NotificationsController {
  constructor(
    @Inject(NOTIFICATION_STORE) private readonly store: NotificationStore,
    @Inject(MESSAGE_BROKER) private readonly broker: MessageBroker,
  ) {}

  /**
   * GET /notifications?user_id=1&limit=20 — one user's reminders, newest first.
   * Internal: core calls it for the dashboard with the shared token; the gateway never exposes it.
   */
  @Get('notifications')
  @UseGuards(InternalTokenGuard)
  async index(@Query('user_id') userId?: string, @Query('limit') limit?: string) {
    const user = Number(userId);

    if (!Number.isInteger(user) || user < 1) {
      throw new BadRequestException({ message: 'user_id must be a positive integer' });
    }

    const parsed = Number.parseInt(limit ?? '20', 10);
    const notifications = await this.store.forUser(user, Number.isFinite(parsed) ? Math.max(1, Math.min(100, parsed)) : 20);

    return { data: notifications.map(presentNotification) };
  }

  @Get('health')
  live() {
    return { status: 'ok' };
  }

  @Get('health/ready')
  async ready() {
    let database = 'ok';

    try {
      await this.store.ping();
    } catch {
      database = 'fail';
    }

    const broker = this.broker.isHealthy() ? 'ok' : 'fail';
    const healthy = database === 'ok' && broker === 'ok';
    const body = { status: healthy ? 'ok' : 'degraded', checks: { database: { status: database }, broker: { driver: this.broker.driver, status: broker } } };

    if (!healthy) {
      throw new HttpException(body, HttpStatus.SERVICE_UNAVAILABLE);
    }

    return body;
  }
}
