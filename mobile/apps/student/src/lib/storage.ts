import { SecureStorage } from '@aparajita/capacitor-secure-storage';

const TOKEN_KEY = 'uvchm_student_token';
const ROLE_KEY = 'uvchm_student_role';
const STUDENT_ID_KEY = 'uvchm_parent_student_id';
const DEVICE_ID_KEY = 'uvchm_device_id';

export type SessionRole = 'student' | 'parent';

async function getItem(key: string): Promise<string | null> {
  try {
    const value = await SecureStorage.get(key);
    return typeof value === 'string' ? value : null;
  } catch {
    return null;
  }
}

async function setItem(key: string, value: string): Promise<void> {
  await SecureStorage.set(key, value);
}

async function removeItem(key: string): Promise<void> {
  try {
    await SecureStorage.remove(key);
  } catch {
    // Ignore missing keys
  }
}

export const tokenStorage = {
  getToken: () => getItem(TOKEN_KEY),
  setToken: (token: string) => setItem(TOKEN_KEY, token),
  getRole: async (): Promise<SessionRole | null> => {
    const role = await getItem(ROLE_KEY);
    return role === 'student' || role === 'parent' ? role : null;
  },
  setRole: (role: SessionRole) => setItem(ROLE_KEY, role),
  getStudentId: () => getItem(STUDENT_ID_KEY),
  setStudentId: (id: number) => setItem(STUDENT_ID_KEY, String(id)),
  getOrCreateDeviceId: async (): Promise<string> => {
    const existing = await getItem(DEVICE_ID_KEY);
    if (existing) return existing;
    const generated =
      typeof crypto !== 'undefined' && 'randomUUID' in crypto
        ? crypto.randomUUID()
        : `dev-${Date.now()}`;
    await setItem(DEVICE_ID_KEY, generated);
    return generated;
  },
  clearSession: async (): Promise<void> => {
    await Promise.all([removeItem(TOKEN_KEY), removeItem(ROLE_KEY), removeItem(STUDENT_ID_KEY)]);
  },
};
