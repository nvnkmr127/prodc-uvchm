export const IDLE_LOCK_MS = 5 * 60 * 1000;

export function isIdleLocked(lastActiveAtMs: number | null, nowMs: number = Date.now()): boolean {
  if (lastActiveAtMs === null) {
    return false;
  }

  return nowMs - lastActiveAtMs >= IDLE_LOCK_MS;
}
