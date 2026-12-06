import { describe, expect, it } from 'vitest';
import { leadCallsOnly, markAlerted, phoneKey, toDeviceCall } from './callMatch';

describe('callMatch', () => {
  it('normalizes phoneKey across national and international formats', () => {
    expect(phoneKey('+91 98765 43210')).toBe('76543210');
    expect(phoneKey('098765-43210')).toBe('76543210');
    expect(phoneKey('123')).toBeNull();
  });

  it('maps Android call types and filters to ERP keys only', () => {
    const rawOut = { id: '1', number: '+919876543210', type: 2, date: 1000, duration: 45 };
    const rawMissed = { id: '2', number: '+14155550000', type: 3, date: 2000, duration: 0 };
    const rawBlocked = { id: '3', number: '+919876543210', type: 6, date: 3000, duration: 0 };

    const out = toDeviceCall(rawOut);
    const missed = toDeviceCall(rawMissed);
    const blocked = toDeviceCall(rawBlocked);

    expect(out?.direction).toBe('outgoing');
    expect(missed?.direction).toBe('incoming');
    expect(blocked).toBeNull();

    const filtered = leadCallsOnly([rawOut, rawMissed], new Set(['76543210']));
    expect(filtered).toHaveLength(1);
    expect(filtered[0]?.externalRef).toBe('1@1000');
  });

  it('marks missed calls already alerted on device', () => {
    const startedAt = new Date(100_000).toISOString();
    const res = markAlerted(
      [{ externalRef: '1@100000', number: '09876543210', direction: 'incoming', startedAt, durationSec: 0 }],
      [{ key: '76543210', at: 105_000 }],
    );
    expect(res[0]?.alertedOnDevice).toBe(true);
  });
});
