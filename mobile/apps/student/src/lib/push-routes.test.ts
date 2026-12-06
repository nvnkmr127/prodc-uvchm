import { describe, expect, it } from 'vitest';
import { studentNotificationRoute } from './push-routes';

describe('studentNotificationRoute', () => {
  it('maps student notification types to app tabs with inbox fallback', () => {
    expect(studentNotificationRoute({ type: 'fee_due' })).toBe('/fees');
    expect(studentNotificationRoute({ type: 'absent' })).toBe('/attendance');
    expect(studentNotificationRoute({ type: 'new_lesson' })).toBe('/learn');
    expect(studentNotificationRoute({ type: 'unknown' })).toBe('/notifications');
  });
});
