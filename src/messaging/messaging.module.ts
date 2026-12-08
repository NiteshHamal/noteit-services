import { Global, Inject, Injectable, Logger, Module, type OnApplicationShutdown } from '@nestjs/common';
import { env, envInt, optionalEnv } from '../common/env.js';
import { InMemoryBroker } from './in-memory.broker.js';
import { MESSAGE_BROKER, type MessageBroker } from './message-broker.js';
import { RabbitMqBroker } from './rabbitmq.broker.js';
import { ServiceBusBroker } from './service-bus.broker.js';

/** Logical queue names, overridable per environment. */
export const Queues = {
  get reminders(): string {
    return env('QUEUE_REMINDERS', 'reminders');
  },
};

/** Picks the broker adapter from BROKER_DRIVER: the only place that knows where the services run. */
export function createBroker(): MessageBroker {
  const driver = env('BROKER_DRIVER', 'rabbitmq');
  const maxDeliveries = envInt('BROKER_MAX_DELIVERIES', 5);

  switch (driver) {
    case 'rabbitmq':
      return new RabbitMqBroker(env('RABBITMQ_URL', 'amqp://guest:guest@localhost:5672'), maxDeliveries);
    case 'servicebus':
      return new ServiceBusBroker({
        connectionString: optionalEnv('SERVICEBUS_CONNECTION_STRING'),
        namespace: optionalEnv('SERVICEBUS_NAMESPACE'),
      });
    case 'memory':
      return new InMemoryBroker(maxDeliveries);
    default:
      throw new Error(`Unknown BROKER_DRIVER "${driver}" (expected rabbitmq, servicebus or memory)`);
  }
}

@Injectable()
class BrokerLifecycle implements OnApplicationShutdown {
  private readonly logger = new Logger('Messaging');

  constructor(@Inject(MESSAGE_BROKER) private readonly broker: MessageBroker) {}

  async onApplicationShutdown(): Promise<void> {
    this.logger.log(`Closing ${this.broker.driver} broker`);
    await this.broker.close();
  }
}

@Global()
@Module({
  providers: [
    {
      provide: MESSAGE_BROKER,
      useFactory: async (): Promise<MessageBroker> => {
        const broker = createBroker();
        await broker.connect();
        new Logger('Messaging').log(`Using ${broker.driver} broker`);

        return broker;
      },
    },
    BrokerLifecycle,
  ],
  exports: [MESSAGE_BROKER],
})
export class MessagingModule {}
