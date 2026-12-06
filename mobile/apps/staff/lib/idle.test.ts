import { describe, expect, it } from 'vitest';
import { IDLE_LOCK_MS, isIdleLocked } from './idle';

describe('isIdleLocked', () => {
  it('locks after 5 minutes of inactivity', () => {
    const base = 1_700_000_000_000;
    expect(isIdleLocked(null, base)).toBe(false);
    expect(isIdleLocked(base, base + IDLE_LOCK_MS - 1)).toBe(false);
    expect(isIdleLocked(base, base + IDLE_LOCK_MS)).toBe(true);
  });
});
