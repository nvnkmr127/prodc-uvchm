import Constants from 'expo-constants';
import * as Device from 'expo-device';
import { Platform } from 'react-native';
import { api } from './api';
import { STAFF_PUSH_CHANNELS } from './push-channels';
import { staffStorage } from './storage';
import { APP_VERSION } from './updates';

export type PushStatus = 'granted' | 'denied' | 'undetermined' | 'unsupported';

export const isExpoGo =
  Constants.executionEnvironment === 'storeClient' || Constants.appOwnership === 'expo';

function notificationsModule(): typeof import('expo-notifications') | null {
  if (Platform.OS === 'web' || isExpoGo) return null;
  try {
    // eslint-disable-next-line @typescript-eslint/no-require-imports
    return require('expo-notifications') as typeof import('expo-notifications');
  } catch {
    return null;
  }
}

let configured = false;
let registeredRaw: string | null = null;
let inflight: Promise<PushStatus> | null = null;

export async function setupNotifications(): Promise<void> {
  const N = notificationsModule();
  if (!N || configured) return;

  N.setNotificationHandler({
    handleNotification: async () => ({
      shouldShowAlert: true,
      shouldShowBanner: true,
      shouldShowList: true,
      shouldPlaySound: true,
      shouldSetBadge: true,
    }),
  });

  if (Platform.OS === 'android') {
    await Promise.all(
      STAFF_PUSH_CHANNELS.map((c) =>
        N.setNotificationChannelAsync(c.id, {
          name: c.name,
          description: c.description,
          importance: c.high ? N.AndroidImportance.HIGH : N.AndroidImportance.DEFAULT,
          sound: 'default',
          showBadge: true,
        }),
      ),
    );
  }

  configured = true;
}

async function registerRaw(raw: string, enabled: boolean): Promise<PushStatus> {
  registeredRaw = raw; // Claim before request so the token listener ignores this read
  try {
    const deviceId = await staffStorage.getOrCreateDeviceId();
    await api.post('/staff/devices/fcm-token', {
      token: raw,
      device_id: deviceId,
      platform: Platform.OS,
      app_version: APP_VERSION,
      notifications_enabled: enabled,
    });
    return enabled ? 'granted' : 'denied';
  } catch (e) {
    registeredRaw = null;
    throw e;
  }
}

export function registerForPush({ prompt = true }: { prompt?: boolean } = {}): Promise<PushStatus> {
  return (inflight ??= (async () => {
    const N = notificationsModule();
    if (!N || !Device.isDevice) return 'unsupported';

    try {
      if (!(await staffStorage.getToken())) return 'undetermined';
      await setupNotifications();

      const existing = await N.getPermissionsAsync();
      let finalStatus = existing.status;
      if (finalStatus !== 'granted' && prompt) {
        const requested = await N.requestPermissionsAsync();
        finalStatus = requested.status;
      }

      if (finalStatus !== 'granted') {
        return 'denied';
      }

      const deviceToken = await N.getDevicePushTokenAsync();
      const raw = String(deviceToken.data);
      if (raw === registeredRaw) {
        return 'granted';
      }

      return await registerRaw(raw, true);
    } catch {
      return 'undetermined';
    } finally {
      inflight = null;
    }
  })());
}

export function onPushTokenChange(): { remove: () => void } | null {
  const N = notificationsModule();
  if (!N) return null;

  return N.addPushTokenListener((event) => {
    const raw = String(event.data);
    if (!raw || raw === registeredRaw) return;
    void registerRaw(raw, true).catch(() => {});
  });
}

export async function unregisterPush(): Promise<void> {
  registeredRaw = null;
  try {
    const deviceId = await staffStorage.getOrCreateDeviceId();
    await api.delete('/staff/devices/fcm-token', { device_id: deviceId });
  } catch {
    // Ignore on sign-out
  }
}

export async function setBadge(count: number): Promise<void> {
  const N = notificationsModule();
  if (!N) return;
  try {
    await N.setBadgeCountAsync(Math.max(0, count));
  } catch {
    // Ignore badge errors on unsupported launchers
  }
}
