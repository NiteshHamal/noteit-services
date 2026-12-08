import { Module } from '@nestjs/common';
import { envBool, envInt } from '../common/env.js';
import { CoreClientModule } from '../core-client/core-client.module.js';
import { MessagingModule } from '../messaging/messaging.module.js';
import { ReminderScheduler, type SchedulerOptions } from './reminder-scheduler.js';
import { SchedulerHealthController } from './scheduler-health.controller.js';
import { SCHEDULER_OPTIONS } from './scheduler.tokens.js';

const MINUTE = 60_000;

@Module({
  imports: [MessagingModule, CoreClientModule],
  controllers: [SchedulerHealthController],
  providers: [
    ReminderScheduler,
    {
      provide: SCHEDULER_OPTIONS,
      useFactory: (): SchedulerOptions => ({
        autoStart: envBool('SCHEDULER_AUTOSTART', true),
        pollIntervalMs: envInt('SCHEDULER_POLL_SECONDS', 60) * 1000,
        leadMs: envInt('REMINDER_LEAD_MINUTES', 15) * MINUTE,
        lookbackMs: envInt('SCHEDULER_LOOKBACK_MINUTES', 5) * MINUTE,
        // Core caps the window at NOTEIT_MAX_REMINDER_WINDOW (24 h by default).
        maxWindowMs: envInt('SCHEDULER_MAX_WINDOW_MINUTES', 60) * MINUTE,
      }),
    },
  ],
})
export class SchedulerModule {}
