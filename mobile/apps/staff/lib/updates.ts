import Constants from 'expo-constants';
import * as Updates from 'expo-updates';

export const APP_VERSION = Constants.expoConfig?.version ?? '1.0.0';

export function isVersionLower(current: string, minimum: string): boolean {
  const cur = current.split('.').map((n) => Number.parseInt(n, 10) || 0);
  const min = minimum.split('.').map((n) => Number.parseInt(n, 10) || 0);
  const len = Math.max(cur.length, min.length);

  for (let i = 0; i < len; i++) {
    const a = cur[i] ?? 0;
    const b = min[i] ?? 0;
    if (a < b) return true;
    if (a > b) return false;
  }

  return false;
}

export async function checkOtaUpdate(): Promise<void> {
  if (__DEV__) {
    return;
  }

  try {
    const update = await Updates.checkForUpdateAsync();
    if (update.isAvailable) {
      await Updates.fetchUpdateAsync();
      await Updates.reloadAsync();
    }
  } catch {
    // Never block app startup on OTA check failure
  }
}
