import * as SecureStore from 'expo-secure-store';

const TOKEN_KEY = 'uvchm_staff_token';
const DEVICE_ID_KEY = 'uvchm_staff_device_id';
const PIN_KEY = 'uvchm_staff_pin';

export const staffStorage = {
  getToken: () => SecureStore.getItemAsync(TOKEN_KEY),
  setToken: (token: string) => SecureStore.setItemAsync(TOKEN_KEY, token),
  clearToken: () => SecureStore.deleteItemAsync(TOKEN_KEY),
  getPin: () => SecureStore.getItemAsync(PIN_KEY),
  setPin: (pin: string) => SecureStore.setItemAsync(PIN_KEY, pin),
  getOrCreateDeviceId: async (): Promise<string> => {
    const existing = await SecureStore.getItemAsync(DEVICE_ID_KEY);
    if (existing) return existing;
    const generated = `staff-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
    await SecureStore.setItemAsync(DEVICE_ID_KEY, generated);
    return generated;
  },
};
