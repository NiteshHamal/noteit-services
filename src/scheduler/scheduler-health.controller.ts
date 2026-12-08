import { Controller, Get, HttpException, HttpStatus, Inject } from '@nestjs/common';
import { CORE_CLIENT, type CoreClient } from '../core-client/core-client.js';
import { MESSAGE_BROKER, type MessageBroker } from '../messaging/message-broker.js';
import { ReminderScheduler } from './reminder-scheduler.js';

/**
 * Container probes. The scheduler serves no other HTTP traffic.
 *   GET /health        liveness: the process is up
 *   GET /health/ready  readiness: broker connected and core's circuit not open, plus the poll status
 */
@Controller('health')
export class SchedulerHealthController {
  constructor(
    @Inject(MESSAGE_BROKER) private readonly broker: MessageBroker,
    @Inject(CORE_CLIENT) private readonly core: CoreClient,
    private readonly scheduler: ReminderScheduler,
  ) {}

  @Get()
  live() {
    return { status: 'ok' };
  }

  @Get('ready')
  ready() {
    const broker = this.broker.isHealthy() ? 'ok' : 'fail';
    const core = this.core.circuitState === 'open' ? 'fail' : 'ok';
    const healthy = broker === 'ok' && core === 'ok';
    const body = {
      status: healthy ? 'ok' : 'degraded',
      checks: {
        broker: { driver: this.broker.driver, status: broker },
        core: { status: core, circuit: this.core.circuitState },
      },
      scheduler: this.scheduler.status(),
    };

    if (!healthy) {
      throw new HttpException(body, HttpStatus.SERVICE_UNAVAILABLE);
    }

    return body;
  }
}
