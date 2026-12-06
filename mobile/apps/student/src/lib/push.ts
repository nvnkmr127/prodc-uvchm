import { Capacitor } from '@capacitor/core';
import { PushNotifications } from '@capacitor/push-notifications';
import { api } from './api';
import { studentNotificationRoute, type StudentPushData } from './push-routes';
import { tokenStorage } from './storage';
import { APP_VERSION } from './version';

export const STUDENT_PUSH_CHANNELS = [
  { id: 'urgent', name: 'Urgent', importance: 5 },
  { id: 'attendance', name: 'Attendance', importance: 4 },
  { id: 'fees', name: 'Fees', importance: 4 },
  { id: 'classes', name: 'Classes & Updates', importance: 3 },
  { id: 'learning', name: 'Learning', importance: 2 },
  { id: 'placements', name: 'Placements', importance: 3 },
  { id: 'announcements', name: 'Announcements', importance: 3 },
  { id: 'account', name: 'Account', importance: 3 },
] as const;

let registeredToken: string | null = null;
let listenersAttached = false;

export async function initStudentPush(
  onNavigate: (path: string) => void,
  onInvalidate: () => void,
): Promise<void> {
  if (!Capacitor.isNativePlatform()) {
    return;
  }

  try {
    await Promise.all(
      STUDENT_PUSH_CHANNELS.map((c) =>
        PushNotifications.createChannel({
          id: c.id,
          name: c.name,
          importance: c.importance,
        }),
      ),
    );

    if (!listenersAttached) {
      listenersAttached = true;

      await PushNotifications.addListener('registration', async (token) => {
        if (!token.value || token.value === registeredToken) return;
        registeredToken = token.value;
        try {
          const deviceId = await tokenStorage.getOrCreateDeviceId();
          await api.post('/auth/device/fcm-token', {
            token: token.value,
            device_id: deviceId,
            platform: Capacitor.getPlatform(),
            app_version: APP_VERSION,
            notifications_enabled: true,
          });
        } catch {
          registeredToken = null;
        }
      });

      await PushNotifications.addListener('pushNotificationReceived', () => {
        onInvalidate();
      });

      await PushNotifications.addListener('pushNotificationActionPerformed', async (action) => {
        const data = (action.notification.data ?? {}) as StudentPushData;
        if (data.notification_id) {
          await api.post(`/notifications/${data.notification_id}/read`).catch(() => {});
          onInvalidate();
        }
        onNavigate(studentNotificationRoute(data));
      });
    }

    const perm = await PushNotifications.checkPermissions();
    if (perm.receive !== 'granted') {
      const requested = await PushNotifications.requestPermissions();
      if (requested.receive !== 'granted') return;
    }

    await PushNotifications.register();
  } catch {
    // Ignore push initialization errors on unsupported devices
  }
}

export async function unregisterStudentPush(): Promise<void> {
  registeredToken = null;
  try {
    const deviceId = await tokenStorage.getOrCreateDeviceId();
    await api.delete('/auth/device/fcm-token', { device_id: deviceId });
  } catch {
    // Ignore on sign-out
  }
}
