import 'reflect-metadata';
import { bootstrapService } from '../common/bootstrap.js';
import { SchedulerModule } from './scheduler.module.js';

// The scheduler is a background worker; it only serves HTTP for container health probes.
await bootstrapService(SchedulerModule, 'scheduler', 3001);
