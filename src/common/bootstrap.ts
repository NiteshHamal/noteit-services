import { ConsoleLogger, type Type } from '@nestjs/common';
import { NestFactory } from '@nestjs/core';
import type { NestExpressApplication } from '@nestjs/platform-express';
import { correlationMiddleware } from './correlation.js';
import { envBool, envInt } from './env.js';

/**
 * Shared bootstrap for every service: JSON logs on stdout (picked up by Log Analytics),
 * proxy-aware client IPs, correlation IDs and graceful shutdown on SIGTERM
 * (container platforms send SIGTERM before they stop a replica).
 */
export async function bootstrapService(module: Type, serviceName: string, defaultPort: number): Promise<NestExpressApplication> {
  const logger = new ConsoleLogger(serviceName, { json: !envBool('LOG_PRETTY', false) });

  const app = await NestFactory.create<NestExpressApplication>(module, { logger });

  app.set('trust proxy', true);
  app.disable('x-powered-by');
  app.use(correlationMiddleware);
  app.enableShutdownHooks();

  const port = envInt('PORT', defaultPort);
  await app.listen(port, '0.0.0.0');
  logger.log(`${serviceName} listening on :${port}`);

  return app;
}
