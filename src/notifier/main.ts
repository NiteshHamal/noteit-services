import 'reflect-metadata';
import { bootstrapService } from '../common/bootstrap.js';
import { NotifierModule } from './notifier.module.js';

await bootstrapService(NotifierModule, 'notifier', 3002);
