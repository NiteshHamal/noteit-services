import { Module } from '@nestjs/common';
import { env, envInt } from '../common/env.js';
import { CORE_CLIENT, CoreClient } from './core-client.js';

@Module({
  providers: [
    {
      provide: CORE_CLIENT,
      useFactory: () =>
        new CoreClient({
          baseUrl: env('CORE_URL', 'http://localhost:8000'),
          token: env('NOTEIT_INTERNAL_TOKEN'),
          timeoutMs: envInt('CORE_TIMEOUT_MS', 5000),
          failureThreshold: envInt('CORE_CIRCUIT_THRESHOLD', 3),
          resetTimeoutMs: envInt('CORE_CIRCUIT_RESET_MS', 30_000),
        }),
    },
  ],
  exports: [CORE_CLIENT],
})
export class CoreClientModule {}
