import * as SecureStore from 'expo-secure-store';
import { useEffect, useState } from 'react';
import { PermissionsAndroid, Platform } from 'react-native';
import NativeCallLog, {
  callLogEmitter,
  type CallEndedEvent,
  type PlaybackStatus,
  type RecordingInfo,
} from '../modules/call-log';
import { api } from './api';
import {
  leadCallsOnly,
  markAlerted,
  readPage,
  recordingFileName,
  toDeviceCall,
  type DeviceCall,
  type MissedAlert,
} from './callMatch';
import { staffStorage } from './storage';

export type { CallEndedEvent, PlaybackStatus, RecordingInfo };

export const callLogAvailable = Platform.OS === 'android' && !!NativeCallLog;
export const CALL_SYNC_TASK = 'uvchm-call-sync';

const SYNC_ENABLED_KEY = 'uvchm_call_sync_enabled';
const CURSOR_KEY = 'uvchm_call_sync_cursor';
const LAST_SYNC_KEY = 'uvchm_call_sync_last';
const WORK_SIM_KEY = 'uvchm_call_work_sim';
const NOTICE_SIGNED_KEY = 'uvchm_call_notice_signed_at';
const BACKFILL_MS = 7 * 24 * 60 * 60 * 1000;
const OVERLAP_MS = 24 * 60 * 60 * 1000;
const PAGE = 200;

let syncListeners: Array<() => void> = [];

function notifySyncListeners(): void {
  syncListeners.forEach((fn) => fn());
}

export async function hasSignedCallNotice(): Promise<boolean> {
  const val = await SecureStore.getItemAsync(NOTICE_SIGNED_KEY);
  return !!val;
}

export async function signCallNotice(): Promise<void> {
  await SecureStore.setItemAsync(NOTICE_SIGNED_KEY, new Date().toISOString());
  const existing = await SecureStore.getItemAsync(SYNC_ENABLED_KEY);
  if (existing === null) {
    // On by default once the staff member signs the notice (07-staff-app.md §6)
    await SecureStore.setItemAsync(SYNC_ENABLED_KEY, '1');
  }
  notifySyncListeners();
}

export async function isCallSyncEnabled(): Promise<boolean> {
  const signed = await hasSignedCallNotice();
  if (!signed) return false;
  const val = await SecureStore.getItemAsync(SYNC_ENABLED_KEY);
  return val !== '0';
}

export async function setCallSyncEnabled(enabled: boolean): Promise<void> {
  await SecureStore.setItemAsync(SYNC_ENABLED_KEY, enabled ? '1' : '0');
  notifySyncListeners();
}

export async function getWorkSimLabel(): Promise<string> {
  return (await SecureStore.getItemAsync(WORK_SIM_KEY)) ?? '';
}

export async function setWorkSimLabel(label: string): Promise<void> {
  await SecureStore.setItemAsync(WORK_SIM_KEY, label.trim());
}

export function useCallSyncStats(): { lastSync: number | null } {
  const [lastSync, setLastSync] = useState<number | null>(null);

  useEffect(() => {
    const load = () => {
      void SecureStore.getItemAsync(LAST_SYNC_KEY)
        .then((v) => setLastSync(v ? Number(v) : null))
        .catch(() => {});
    };
    load();
    syncListeners.push(load);
    return () => {
      syncListeners = syncListeners.filter((l) => l !== load);
    };
  }, []);

  return { lastSync };
}

export async function hasCallLogPermission(): Promise<boolean> {
  if (Platform.OS !== 'android') return false;
  return PermissionsAndroid.check(PermissionsAndroid.PERMISSIONS.READ_CALL_LOG);
}

export async function requestCallLogPermission(): Promise<boolean> {
  if (Platform.OS !== 'android') return false;
  const result = await PermissionsAndroid.requestMultiple([
    PermissionsAndroid.PERMISSIONS.READ_CALL_LOG,
    PermissionsAndroid.PERMISSIONS.READ_PHONE_STATE,
  ]);
  return (
    result[PermissionsAndroid.PERMISSIONS.READ_CALL_LOG] ===
    PermissionsAndroid.RESULTS.GRANTED
  );
}

export async function refreshCallerDirectory(): Promise<void> {
  if (!callLogAvailable || !NativeCallLog?.syncLeadsDirectory) return;
  try {
    const directory = await api.get<Record<string, string>>('/staff/calls/caller-directory');
    NativeCallLog.syncLeadsDirectory(directory);
  } catch {
    // Non-fatal: caller ID falls back to no overlay
  }
}

export async function clearCallerDirectory(): Promise<void> {
  if (!callLogAvailable || !NativeCallLog?.syncLeadsDirectory) return;
  try {
    NativeCallLog.syncLeadsDirectory({});
  } catch {
    // Ignore
  }
}

export async function syncCallsNow(): Promise<{
  received: number;
  matched: number;
  logged: number;
} | null> {
  if (!callLogAvailable || !NativeCallLog?.getCallsSince) return null;
  if (!(await isCallSyncEnabled())) return null;
  if (!(await hasCallLogPermission())) return null;

  const keys = await api.get<string[]>('/staff/calls/numbers');
  if (!keys.length) return { received: 0, matched: 0, logged: 0 };

  const keySet = new Set(keys);
  const savedCursor = await SecureStore.getItemAsync(CURSOR_KEY);
  const sinceMs = savedCursor
    ? Math.max(0, Number(savedCursor) - OVERLAP_MS)
    : Date.now() - BACKFILL_MS;

  const raw = await NativeCallLog.getCallsSince(sinceMs, PAGE);
  const { calls, cursor } = readPage(raw, PAGE);
  const deviceCalls: DeviceCall[] = leadCallsOnly(calls, keySet);

  const alerts: MissedAlert[] = NativeCallLog.getMissedAlerts ? NativeCallLog.getMissedAlerts() : [];
  const filtered = markAlerted(deviceCalls, alerts);
  const workSim = await getWorkSimLabel();
  const deviceId = await staffStorage.getOrCreateDeviceId();

  let totalMatched = 0;
  let totalLogged = 0;
  let totalReceived = 0;

  if (filtered.length > 0) {
    const payload = filtered.map((c) => ({
      external_ref: c.externalRef,
      number: c.number,
      direction: c.direction,
      started_at: c.startedAt,
      duration_sec: c.durationSec,
      sim_label: workSim || undefined,
      alerted_on_device: c.alertedOnDevice,
    }));

    const res = await api.post<{
      received: number;
      matched: number;
      logged: number;
    }>('/staff/calls/sync', { device_id: deviceId, calls: payload });

    totalReceived = res.received;
    totalMatched = res.matched;
    totalLogged = res.logged;
  }

  if (cursor > 0) {
    await SecureStore.setItemAsync(CURSOR_KEY, String(cursor));
  }
  await SecureStore.setItemAsync(LAST_SYNC_KEY, String(Date.now()));
  notifySyncListeners();

  return { received: totalReceived, matched: totalMatched, logged: totalLogged };
}

export async function uploadCallRecording(
  externalRef: string,
  fileUri: string,
  originalName: string,
  mimeType = 'audio/mp4',
  durationSeconds?: number,
): Promise<void> {
  const form = new FormData();
  form.append('recording', {
    uri: fileUri,
    name: recordingFileName(externalRef, originalName),
    type: mimeType,
  } as unknown as Blob);
  if (durationSeconds !== undefined) {
    form.append('duration_seconds', String(durationSeconds));
  }
  await api.post('/staff/calls/recordings', form);
}

export async function getCallRecordingUrl(callLogId: number): Promise<string> {
  const res = await api.get<{ url: string }>(`/staff/calls/${callLogId}/recording`);
  return res.url;
}

export { callLogEmitter };
