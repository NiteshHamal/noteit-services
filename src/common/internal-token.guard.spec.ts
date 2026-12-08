import { type ExecutionContext, NotFoundException, UnauthorizedException } from '@nestjs/common';
import { InternalTokenGuard, sameSecret } from './internal-token.guard.js';

const contextWith = (authorization?: string) =>
  ({ switchToHttp: () => ({ getRequest: () => ({ headers: authorization === undefined ? {} : { authorization } }) }) }) as unknown as ExecutionContext;

describe('InternalTokenGuard', () => {
  it('lets the right bearer token through', () => {
    expect(new InternalTokenGuard('s3cret').canActivate(contextWith('Bearer s3cret'))).toBe(true);
  });

  it.each([undefined, '', 'Bearer ', 'Bearer wrong', 's3cret', 'Basic s3cret'])('rejects %j with 401', (header) => {
    expect(() => new InternalTokenGuard('s3cret').canActivate(contextWith(header))).toThrow(UnauthorizedException);
  });

  it.each([undefined, ''])('hides the endpoint (404) when the token is %j', (token) => {
    expect(() => new InternalTokenGuard(token).canActivate(contextWith('Bearer anything'))).toThrow(NotFoundException);
  });
});

describe('sameSecret', () => {
  it('compares values of any length', () => {
    expect(sameSecret('abc', 'abc')).toBe(true);
    expect(sameSecret('abc', 'abcd')).toBe(false);
    expect(sameSecret('', 'abc')).toBe(false);
  });
});
