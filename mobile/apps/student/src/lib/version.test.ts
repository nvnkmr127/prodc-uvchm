import { describe, expect, it } from 'vitest';
import { isVersionLower } from './version';

describe('isVersionLower', () => {
  it('compares semver strings accurately', () => {
    expect(isVersionLower('1.0.0', '1.0.1')).toBe(true);
    expect(isVersionLower('1.2.0', '1.10.0')).toBe(true);
    expect(isVersionLower('1.0.0', '1.0.0')).toBe(false);
    expect(isVersionLower('2.0.0', '1.9.9')).toBe(false);
  });
});
