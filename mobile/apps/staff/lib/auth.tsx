import type { StaffMe } from '@uvchm/schemas';
import { createContext, useContext, useEffect, useState, type ReactNode } from 'react';
import { Platform } from 'react-native';
import { api } from './api';
import { unregisterPush } from './push';
import { staffStorage } from './storage';
import { APP_VERSION } from './updates';

interface LoginResponse {
  otp_required: boolean;
  token?: string;
  user?: StaffMe;
}

interface AuthContextValue {
  user: StaffMe | null;
  ready: boolean;
  login: (email: string, password: string) => Promise<{ otpRequired: boolean }>;
  verifyOtp: (email: string, otp: string) => Promise<void>;
  logout: () => Promise<void>;
}

const AuthContext = createContext<AuthContextValue | null>(null);

export function AuthProvider({ children }: { children: ReactNode }) {
  const [user, setUser] = useState<StaffMe | null>(null);
  const [ready, setReady] = useState(false);

  useEffect(() => {
    void (async () => {
      const token = await staffStorage.getToken();
      if (token) {
        try {
          const me = await api.get<StaffMe>('/staff/me');
          setUser(me);
        } catch {
          await staffStorage.clearToken();
        }
      }
      setReady(true);
    })();
  }, []);

  const login = async (email: string, password: string) => {
    const deviceId = await staffStorage.getOrCreateDeviceId();
    const res = await api.post<LoginResponse>('/staff/auth/login', {
      email,
      password,
      device_id: deviceId,
      device_name: `Android Staff (${Platform.OS})`,
      platform: Platform.OS,
      app_version: APP_VERSION,
    });

    if (res.otp_required) {
      return { otpRequired: true };
    }

    if (res.token && res.user) {
      await staffStorage.setToken(res.token);
      setUser(res.user);
    }

    return { otpRequired: false };
  };

  const verifyOtp = async (email: string, otp: string) => {
    const deviceId = await staffStorage.getOrCreateDeviceId();
    const res = await api.post<{ token: string; user: StaffMe }>('/staff/auth/verify-otp', {
      email,
      otp,
      device_id: deviceId,
      device_name: `Android Staff (${Platform.OS})`,
      platform: Platform.OS,
      app_version: APP_VERSION,
    });
    await staffStorage.setToken(res.token);
    setUser(res.user);
  };

  const logout = async () => {
    await unregisterPush();
    try {
      await api.post('/staff/auth/logout');
    } catch {
      // Clear local token regardless
    }
    await staffStorage.clearToken();
    setUser(null);
  };

  return (
    <AuthContext.Provider value={{ user, ready, login, verifyOtp, logout }}>
      {children}
    </AuthContext.Provider>
  );
}

export function useAuth() {
  const ctx = useContext(AuthContext);
  if (!ctx) {
    throw new Error('useAuth must be used inside AuthProvider');
  }
  return ctx;
}
