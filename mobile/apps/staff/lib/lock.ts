import * as LocalAuthentication from 'expo-local-authentication';

export { IDLE_LOCK_MS, isIdleLocked } from './idle';

export async function authenticateWithDevice(): Promise<boolean> {
  try {
    const hasHardware = await LocalAuthentication.hasHardwareAsync();
    if (!hasHardware) {
      return false;
    }

    const result = await LocalAuthentication.authenticateAsync({
      promptMessage: 'Unlock UVCHM Staff',
      fallbackLabel: 'Use PIN',
    });

    return result.success;
  } catch {
    return false;
  }
}
