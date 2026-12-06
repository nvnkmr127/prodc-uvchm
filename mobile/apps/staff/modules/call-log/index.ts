import { EventEmitter, requireOptionalNativeModule } from "expo";

export type RawCall = {
  id: string;
  number: string;
  type: number;
  date: number;
  duration: number;
  name?: string;
};

export type RecordingInfo = {
  id: string;
  name: string;
  uri: string;
  duration: number;
  date: number;
  size: number;
  mimeType: string;
};

export type PlaybackStatus = {
  isPlaying: boolean;
  isPaused?: boolean;
  positionMs: number;
  durationMs: number;
  currentUri: string;
};

export type CallEndedEvent = {
  id: string;
  externalRef: string;
  number: string;
  direction: "incoming" | "outgoing";
  durationSec: number;
  startedAt: number;
  leadId?: string;
  leadName?: string;
};

export type CallLogNative = {
  getCallsSince(sinceMs: number, limit: number): Promise<RawCall[]>;
  getRecentCalls?(limit: number): Promise<RawCall[]>;
  // Caller ID directory, replacing the stored one ({} clears it). Key: the number's last 8 digits
  // (phoneKey). Value: JSON {"leadId","name","line"} — e.g. {"name":"Ravi Kumar","line":"Interested · ₹1.5L"}.
  syncLeadsDirectory(leads: Record<string, string>): void;
  // The caller ID pop-up needs "Display over other apps", granted in system settings.
  canDrawOverlays(): boolean;
  // Hide the app from screenshots / recents (FLAG_SECURE).
  setSecure?(enabled: boolean): void;
  // Missed calls from leads this phone alerted about the moment they ended (last 2 days).
  getMissedAlerts(): { key: string; at: number }[];
  openOverlaySettings(): void;
  // Call Recordings detection & playback
  findRecordingsForCall(number: string, dateMs: number, durationSec: number, name?: string): Promise<RecordingInfo[]>;
  getCallRecordings(sinceMs: number, limit: number): Promise<RecordingInfo[]>;
  playRecording(uri: string): Promise<boolean>;
  pauseRecording(): boolean;
  stopRecording(): boolean;
  getPlaybackStatus(): PlaybackStatus;
  addListener(eventName: string, listener: (...args: any[]) => void): { remove: () => void };
  removeListener(eventName: string, listener: (...args: any[]) => void): void;
};

// Android only (iOS gives apps no call log) and only in a build that includes the module — null in
// Expo Go, on iOS and on web.
const NativeCallLog = requireOptionalNativeModule<CallLogNative>("CallLog");

export default NativeCallLog;

export const callLogEmitter = NativeCallLog ? new EventEmitter(NativeCallLog as any) : null;
