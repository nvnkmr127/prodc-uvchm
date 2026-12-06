import { QueryClient, QueryClientProvider, useQuery } from '@tanstack/react-query';
import type { AppConfig } from '@uvchm/schemas';
import { Redirect, Stack, useSegments } from 'expo-router';
import { useEffect, useRef, useState } from 'react';
import { AppState, Linking, Pressable, Text, View } from 'react-native';
import { PushHandler } from '../components/PushHandler';
import { api } from '../lib/api';
import { AuthProvider, useAuth } from '../lib/auth';
import { initCrashlytics } from '../lib/crashlytics';
import { authenticateWithDevice, isIdleLocked } from '../lib/lock';
import { APP_VERSION, checkOtaUpdate, isVersionLower } from '../lib/updates';

const queryClient = new QueryClient();

function RootNavigator() {
  const { user, ready } = useAuth();
  const segments = useSegments();
  const [locked, setLocked] = useState(false);
  const lastActiveRef = useRef<number | null>(null);

  const { data: appConfig } = useQuery({
    queryKey: ['app-config'],
    queryFn: () => api.get<AppConfig>('/app-config'),
    retry: 1,
  });

  useEffect(() => {
    void initCrashlytics();
    void checkOtaUpdate();

    const sub = AppState.addEventListener('change', (state) => {
      if (state === 'background' || state === 'inactive') {
        lastActiveRef.current = Date.now();
      } else if (state === 'active' && user && isIdleLocked(lastActiveRef.current)) {
        setLocked(true);
      }
    });

    return () => sub.remove();
  }, [user]);

  if (appConfig?.maintenance_mode) {
    return (
      <View style={{ flex: 1, justifyContent: 'center', alignItems: 'center', padding: 24 }}>
        <Text style={{ fontSize: 20, fontWeight: '700' }}>Scheduled Maintenance</Text>
        <Text style={{ marginTop: 8, textAlign: 'center', color: '#475569' }}>
          UVCHM Staff is temporarily unavailable for maintenance.
        </Text>
      </View>
    );
  }

  if (appConfig && isVersionLower(APP_VERSION, appConfig.staff.min_version)) {
    return (
      <View style={{ flex: 1, justifyContent: 'center', alignItems: 'center', padding: 24 }}>
        <Text style={{ fontSize: 20, fontWeight: '700' }}>Update Required</Text>
        <Text style={{ marginTop: 8, textAlign: 'center', color: '#475569' }}>
          Please install UVCHM Staff v{appConfig.staff.latest_version} to continue.
        </Text>
        {appConfig.staff.apk_url !== '' && (
          <Pressable
            onPress={() => void Linking.openURL(appConfig.staff.apk_url)}
            style={{ marginTop: 16, backgroundColor: '#2563eb', padding: 12, borderRadius: 8 }}
          >
            <Text style={{ color: '#fff', fontWeight: '600' }}>Download Update</Text>
          </Pressable>
        )}
      </View>
    );
  }

  if (locked && user) {
    return (
      <View style={{ flex: 1, justifyContent: 'center', alignItems: 'center', padding: 24 }}>
        <Text style={{ fontSize: 20, fontWeight: '700' }}>App Locked</Text>
        <Pressable
          onPress={() => {
            void (async () => {
              const ok = await authenticateWithDevice();
              if (ok) {
                lastActiveRef.current = Date.now();
                setLocked(false);
              }
            })();
          }}
          style={{ marginTop: 16, backgroundColor: '#2563eb', padding: 12, borderRadius: 8 }}
        >
          <Text style={{ color: '#fff', fontWeight: '600' }}>Unlock with Biometrics / PIN</Text>
        </Pressable>
      </View>
    );
  }

  if (!ready) {
    return null;
  }

  const inLogin = segments[0] === 'login';
  if (!user && !inLogin) {
    return <Redirect href="/login" />;
  }
  if (user && inLogin) {
    return <Redirect href="/(tabs)" />;
  }

  return <Stack screenOptions={{ headerShown: false }} />;
}

export default function RootLayout() {
  return (
    <QueryClientProvider client={queryClient}>
      <AuthProvider>
        <PushHandler />
        <RootNavigator />
      </AuthProvider>
    </QueryClientProvider>
  );
}
