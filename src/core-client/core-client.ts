import { CircuitBreaker, type CircuitState } from '../common/circuit-breaker.js';
import { CORRELATION_HEADER } from '../common/correlation.js';

export const CORE_CLIENT = Symbol('CORE_CLIENT');

/** One item from core's GET /api/internal/v1/reminders (App\DataTransferObjects\Reminder::toArray). */
export interface CoreReminder {
  key: string;
  user_id: number;
  kind: 'todo' | 'event';
  ref_id: number;
  title: string;
  at: string;
}

export interface CoreClientOptions {
  baseUrl: string;
  token: string;
  timeoutMs: number;
  /** Consecutive failures before the circuit opens (default 3). */
  failureThreshold?: number;
  /** How long to fail fast before trying core again (default 30 s). */
  resetTimeoutMs?: number;
}

/** Core answered with a 4xx: the request itself is wrong (bad window, wrong token …). */
export class CoreRejectedError extends Error {
  constructor(
    readonly status: number,
    readonly body: string,
  ) {
    super(`Core rejected the request with HTTP ${status}`);
    this.name = 'CoreRejectedError';
  }
}

/** Network error, timeout, 5xx, or the circuit is open: core is (temporarily) unavailable. */
export class CoreUnavailableError extends Error {
  constructor(message: string, options?: { cause?: unknown }) {
    super(message, options);
    this.name = 'CoreUnavailableError';
  }
}

/**
 * Typed client for core's internal API (/api/internal/v1). Every call has a hard timeout,
 * forwards the correlation ID, and goes through a circuit breaker so a struggling core
 * is not hammered by retries.
 */
export class CoreClient {
  private readonly breaker: CircuitBreaker;

  constructor(
    private readonly options: CoreClientOptions,
    breaker?: CircuitBreaker,
  ) {
    this.breaker =
      breaker ?? new CircuitBreaker({ failureThreshold: options.failureThreshold ?? 3, resetTimeoutMs: options.resetTimeoutMs ?? 30_000 });
  }

  get circuitState(): CircuitState {
    return this.breaker.currentState;
  }

  /** Open to-dos falling due and events starting in [from, to], across all users, in time order. */
  async remindersBetween(from: Date, to: Date, correlationId: string): Promise<CoreReminder[]> {
    const query = new URLSearchParams({ from: from.toISOString(), to: to.toISOString() });
    const body = await this.get<{ data?: unknown }>(`/reminders?${query}`, correlationId);

    if (!Array.isArray(body?.data)) {
      throw new CoreUnavailableError('Core returned an unexpected reminders payload');
    }

    return body.data as CoreReminder[];
  }

  private async get<T>(path: string, correlationId: string): Promise<T> {
    if (!this.breaker.allowRequest()) {
      throw new CoreUnavailableError(`Circuit open: not calling core for ${path}`);
    }

    let response: Response;

    try {
      response = await fetch(`${this.options.baseUrl.replace(/\/$/, '')}/api/internal/v1${path}`, {
        headers: {
          Accept: 'application/json',
          Authorization: `Bearer ${this.options.token}`,
          [CORRELATION_HEADER]: correlationId,
        },
        signal: AbortSignal.timeout(this.options.timeoutMs),
      });
    } catch (error) {
      this.breaker.recordFailure();
      throw new CoreUnavailableError(`Core request to ${path} failed`, { cause: error });
    }

    if (response.status >= 500) {
      this.breaker.recordFailure();
      throw new CoreUnavailableError(`Core responded with HTTP ${response.status} for ${path}`);
    }

    // Core answered, so it is up, even if it did not like the request.
    this.breaker.recordSuccess();

    if (response.status >= 400) {
      throw new CoreRejectedError(response.status, (await response.text()).slice(0, 2000));
    }

    try {
      return (await response.json()) as T;
    } catch (error) {
      throw new CoreUnavailableError(`Core returned invalid JSON for ${path}`, { cause: error });
    }
  }
}
