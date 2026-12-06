const digits = (v: string): string => v.replace(/\D/g, '');

// Pure call-log helpers (no React Native imports, so they run under `npx tsx`).

export type RawCall = { id: string; number: string; type: number; date: number; duration: number };
export type DeviceCall = {
  externalRef: string;
  number: string;
  direction: "outgoing" | "incoming";
  startedAt: string;
  durationSec: number;
  alertedOnDevice?: boolean; // a missed call this phone already notified about — the server won't push it again
};

// Missed-call alerts the native receiver showed the moment the call ended: { key: phoneKey, at: ring start }.
export type MissedAlert = { key: string; at: number };
const ALERT_MATCH_MS = 2 * 60 * 1000; // ring start (receiver) vs call start (call log): same moment, give or take

// Flags the unanswered incoming calls this phone already alerted about.
export function markAlerted(calls: DeviceCall[], alerts: MissedAlert[]): DeviceCall[] {
  if (!alerts.length) return calls;
  return calls.map((c) => {
    if (c.direction !== "incoming" || c.durationSec > 0) return c;
    const key = phoneKey(c.number);
    const t = new Date(c.startedAt).getTime();
    return alerts.some((a) => a.key === key && Math.abs(a.at - t) < ALERT_MATCH_MS) ? { ...c, alertedOnDevice: true } : c;
  });
}

// Android CallLog.Calls.TYPE. Voicemail (4) and blocked (6) aren't conversations with the lead.
export const OUTGOING = 2;
const INCOMING = new Set([1, 3, 7]); // incoming, missed, answered on another device (5 = declined by the rep: not synced)

export function toDeviceCall(c: RawCall): DeviceCall | null {
  const direction = c.type === OUTGOING ? "outgoing" : INCOMING.has(c.type) ? "incoming" : null;
  if (!direction || !digits(c.number)) return null;
  return {
    // Row id + start time: unique across the rep's phones, stable across syncs (the server dedupes on it).
    externalRef: `${c.id}@${c.date}`,
    number: c.number,
    direction,
    startedAt: new Date(c.date).toISOString(),
    durationSec: Math.max(0, Math.round(c.duration)),
  };
}

// Same key as the server's phoneKey (src/domains/leads/callSync.ts): the last 8 digits, so every way
// of writing a number agrees — "+91 98765 43210" / "098765 43210", "+971 50 123 4567" / "050 123 4567",
// 8-digit Singapore numbers. The server re-checks the full number before logging anything.
export function phoneKey(phone: string | null | undefined): string | null {
  const d = digits(phone ?? '');
  return d.length < 6 ? null : d.slice(-8);
}

export function samePhone(a: string, b: string) {
  const x = phoneKey(a);
  return !!x && x === phoneKey(b);
}

// Only calls with a lead's number leave the phone — personal calls are never sent.
export function leadCallsOnly(calls: RawCall[], leadKeys: Set<string>): DeviceCall[] {
  return calls
    .filter((c) => leadKeys.has(phoneKey(c.number) ?? ""))
    .map(toDeviceCall)
    .filter((c): c is DeviceCall => !!c);
}

// The outgoing call to `phone` that started at/after `since` — the newest one, if several.
export function findOutgoing(calls: RawCall[], phone: string, since: number): RawCall | undefined {
  return calls
    .filter((c) => c.type === OUTGOING && c.date >= since && samePhone(c.number, phone))
    .reduce<RawCall | undefined>((newest, c) => (!newest || c.date > newest.date ? c : newest), undefined);
}

// One page of NativeCallLog.getCallsSince(cursor, pageSize), whatever order the native side returns it
// in: calls oldest first, where the next page starts, and whether there is one. Oldest-first pages
// walk forward with no gaps. A newest-first page is the latest `pageSize` calls, and there's no way
// to ask for the ones before it — so stop there (truncated) instead of re-reading the same window.
export function readPage(raw: RawCall[], pageSize: number): { calls: RawCall[]; cursor: number; more: boolean; truncated: boolean } {
  const calls = [...raw].sort((a, b) => a.date - b.date);
  const first = raw[0];
  const last = raw[raw.length - 1];
  const newestFirst = raw.length > 1 && first !== undefined && last !== undefined && first.date > last.date;
  const full = raw.length >= pageSize;
  const lastSorted = calls[calls.length - 1];
  return {
    calls,
    cursor: lastSorted ? lastSorted.date + 1 : 0,
    more: full && !newestFirst,
    truncated: full && newestFirst,
  };
}

export function formatTalkTime(sec: number) {
  const m = Math.floor(sec / 60);
  const s = sec % 60;
  return m ? `${m}m ${s}s` : `${s}s`;
}

export type ParsedCall = {
  direction: "incoming" | "outgoing" | "missed";
  status: string;
  durationLabel: string | null;
  note: string | null;
};

export function parseCallContent(content: string | null): ParsedCall {
  if (!content) {
    return { direction: "outgoing", status: "Call", durationLabel: null, note: null };
  }
  const lines = content.split("\n");
  const firstLine = lines[0] ?? '';
  const noteLine = lines.slice(1).join("\n").replace(/^Note:\s*/i, "").trim() || null;

  const durationMatch = firstLine.match(/\(([^)]+)\)$/);
  const durationLabel = durationMatch?.[1] ?? null;
  const cleanLine = firstLine.replace(/\s*\([^)]+\)$/, "").trim();

  let direction: "incoming" | "outgoing" | "missed" = "outgoing";
  let status = cleanLine;

  if (cleanLine.toLowerCase().includes("missed call")) {
    direction = "missed";
    status = "Missed";
  } else if (cleanLine.startsWith("Incoming call")) {
    direction = "incoming";
    status = cleanLine.replace(/^Incoming call\s*[—–-]\s*/, "") || "Answered";
  } else if (cleanLine.startsWith("Called")) {
    direction = "outgoing";
    status = cleanLine.replace(/^Called\s*[—–-]\s*/, "") || "Completed";
  }

  return { direction, status: status || "Call", durationLabel, note: noteLine };
}

// A call's recording is uploaded as "call_<ref>__<original name>", so the timeline finds it by the call's
// externalRef (returned on each call activity) — not by guessing from upload times. The original name
// stays last so the server still sees the file's extension.
const refTag = (externalRef: string) => `call_${externalRef.replace(/[^a-zA-Z0-9]/g, "-")}__`;

export const recordingFileName = (externalRef: string, name: string) => `${refTag(externalRef)}${name}`.slice(0, 255);

export function recordingForCall<T extends { fileName: string }>(externalRef: string | null | undefined, attachments: T[]): T | undefined {
  if (!externalRef) return undefined;
  const tag = refTag(externalRef);
  return attachments.find((a) => a.fileName.startsWith(tag));
}

// For display: the device's file name, without the tag.
export const recordingDisplayName = (fileName: string) => fileName.replace(/^call_[a-zA-Z0-9-]*__/, "");
