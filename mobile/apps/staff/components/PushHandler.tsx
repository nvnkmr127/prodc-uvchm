import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useRootNavigationState, useRouter } from 'expo-router';
import { useEffect, useRef, useState } from 'react';
import { AppState, Platform } from 'react-native';
import { api } from '../lib/api';
import { useAuth } from '../lib/auth';
import {
  isExpoGo,
  onPushTokenChange,
  registerForPush,
  setBadge,
  setupNotifications,
} from '../lib/push';
import { staffNotificationRoute, type PushPayloadData } from '../lib/push-routes';

export function PushHandler() {
  const { user, ready } = useAuth();
  const navReady = !!useRootNavigationState()?.key;
  const router = useRouter();
  const qc = useQueryClient();
  const handled = useRef(new Set<string>());
  const [tap, setTap] = useState<{ id: string; data: PushPayloadData } | null>(null);
  const enabled = Platform.OS !== 'web' && !isExpoGo;

  const { data: badge } = useQuery({
    queryKey: ['staff-unread-count'],
    queryFn: () => api.get<{ unread_count: number }>('/staff/notifications/unread-count'),
    enabled: !!user,
  });

  useEffect(() => {
    if (enabled && user && badge?.unread_count !== undefined) {
      void setBadge(badge.unread_count);
    }
  }, [enabled, user, badge?.unread_count]);

  useEffect(() => {
    if (!enabled || !user) return;
    void registerForPush();
    const sub = onPushTokenChange();
    const app = AppState.addEventListener(
      'change',
      (s) => s === 'active' && void registerForPush({ prompt: false }),
    );
    return () => {
      sub?.remove();
      app.remove();
    };
  }, [enabled, user]);

  useEffect(() => {
    if (!enabled) return;
    void setupNotifications();

    let tapSub: { remove: () => void } | undefined;
    let recvSub: { remove: () => void } | undefined;

    try {
      // eslint-disable-next-line @typescript-eslint/no-require-imports
      const N = require('expo-notifications') as typeof import('expo-notifications');
      const open = (id: string, data: PushPayloadData) => setTap({ id, data });

      N.getLastNotificationResponseAsync()
        .then(
          (r) =>
            r &&
            open(
              r.notification.request.identifier,
              (r.notification.request.content.data ?? {}) as PushPayloadData,
            ),
        )
        .catch(() => {});

      tapSub = N.addNotificationResponseReceivedListener((r) =>
        open(
          r.notification.request.identifier,
          (r.notification.request.content.data ?? {}) as PushPayloadData,
        ),
      );

      recvSub = N.addNotificationReceivedListener(() => {
        void qc.invalidateQueries({ queryKey: ['staff-notifications'] });
        void qc.invalidateQueries({ queryKey: ['staff-unread-count'] });
      });
    } catch {
      // Ignore in unsupported environments
    }

    return () => {
      tapSub?.remove();
      recvSub?.remove();
    };
  }, [enabled, qc]);

  useEffect(() => {
    if (!tap || !ready || !navReady || !user) return;
    setTap(null);

    const { id, data } = tap;
    if (handled.current.has(id)) return;
    handled.current.add(id);

    // Ignore notifications meant for a different account on this phone
    if (data.recipient_id && String(data.recipient_id) !== String(user.id)) {
      return;
    }

    if (data.notification_id) {
      void api
        .post(`/staff/notifications/${data.notification_id}/read`)
        .then(() => {
          void qc.invalidateQueries({ queryKey: ['staff-notifications'] });
          void qc.invalidateQueries({ queryKey: ['staff-unread-count'] });
        })
        .catch(() => {});
    }

    router.push(staffNotificationRoute(data) as never);
  }, [tap, ready, navReady, user, router, qc]);

  return null;
}
