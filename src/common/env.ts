/**
 * Typed access to environment variables. Configuration is read once at bootstrap
 * (twelve-factor style), so the same image runs under docker compose and on Azure.
 */
export function env(name: string, fallback?: string): string {
  const value = process.env[name];

  if (value !== undefined && value !== '') {
    return value;
  }

  if (fallback !== undefined) {
    return fallback;
  }

  throw new Error(`Missing required environment variable ${name}`);
}

export function optionalEnv(name: string): string | undefined {
  const value = process.env[name];

  return value === undefined || value === '' ? undefined : value;
}

export function envInt(name: string, fallback: number): number {
  const raw = optionalEnv(name);

  if (raw === undefined) {
    return fallback;
  }

  const parsed = Number(raw);

  if (!Number.isInteger(parsed)) {
    throw new Error(`Environment variable ${name} must be an integer, got "${raw}"`);
  }

  return parsed;
}

export function envBool(name: string, fallback: boolean): boolean {
  const raw = optionalEnv(name);

  return raw === undefined ? fallback : ['1', 'true', 'yes', 'on'].includes(raw.toLowerCase());
}
