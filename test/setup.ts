import 'reflect-metadata';
import { Logger } from '@nestjs/common';

// Keep test output readable; assertions cover what the logs would say.
Logger.overrideLogger(false);
