import { describe, expect, it } from 'vitest';
import { buildMenuForPermissions } from './menu';

describe('buildMenuForPermissions', () => {
  it('shows only modules matching the staff member permissions', () => {
    const items = buildMenuForPermissions(['take attendance', 'view call logs']);
    const keys = items.map((i) => i.key);

    expect(keys).toContain('dashboard');
    expect(keys).toContain('attendance');
    expect(keys).toContain('calls');
    expect(keys).toContain('devices');
    expect(keys).not.toContain('fees');
    expect(keys).not.toContain('admissions');
  });

  it('shows all modules for super-admin', () => {
    const items = buildMenuForPermissions([], ['super-admin']);
    expect(items.some((i) => i.key === 'fees')).toBe(true);
    expect(items.some((i) => i.key === 'calls')).toBe(true);
  });
});
