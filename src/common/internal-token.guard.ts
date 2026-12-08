import { createHash, timingSafeEqual } from 'node:crypto';
import { type CanActivate, type ExecutionContext, Inject, Injectable, NotFoundException, UnauthorizedException } from '@nestjs/common';
import type { Request } from 'express';

export const INTERNAL_TOKEN = Symbol('INTERNAL_TOKEN');

/** Compares two secrets in constant time (hashing first makes the lengths equal). */
export function sameSecret(given: string, expected: string): boolean {
  const digest = (value: string) => createHash('sha256').update(value, 'utf8').digest();

  return timingSafeEqual(digest(given), digest(expected));
}

/**
 * Guards service-to-service endpoints with the shared NOTEIT_INTERNAL_TOKEN, mirroring
 * core's AuthenticateInternalService middleware: 404 when no token is configured (the API is off),
 * 401 when the bearer token is missing or wrong.
 */
@Injectable()
export class InternalTokenGuard implements CanActivate {
  constructor(@Inject(INTERNAL_TOKEN) private readonly token: string | undefined) {}

  canActivate(context: ExecutionContext): boolean {
    if (!this.token) {
      throw new NotFoundException();
    }

    const header = context.switchToHttp().getRequest<Request>().headers.authorization ?? '';
    const given = header.startsWith('Bearer ') ? header.slice(7).trim() : '';

    if (given === '' || !sameSecret(given, this.token)) {
      throw new UnauthorizedException();
    }

    return true;
  }
}
