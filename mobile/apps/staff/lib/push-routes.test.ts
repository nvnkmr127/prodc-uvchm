import { describe, expect, it } from 'vitest';
import { staffNotificationRoute } from './push-routes';

describe('staffNotificationRoute', () => {
  it('routes known notification types and falls back to inbox', () => {
    expect(staffNotificationRoute({ type: 'missed_call' })).toBe('/calls');
    expect(staffNotificationRoute({ type: 'leave_request' })).toBe('/approvals');
    expect(staffNotificationRoute({ type: 'new_device_login' })).toBe('/notification-settings');
    expect(staffNotificationRoute({ type: 'unknown_event' })).toBe('/notifications');
  });
});
