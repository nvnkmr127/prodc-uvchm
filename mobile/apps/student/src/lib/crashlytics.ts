import { Capacitor } from '@capacitor/core';
import { FirebaseCrashlytics } from '@capacitor-firebase/crashlytics';

export async function initCrashlytics(): Promise<void> {
  if (!Capacitor.isNativePlatform()) {
    return;
  }

  try {
    await FirebaseCrashlytics.setEnabled({ enabled: true });
  } catch {
    // Never crash startup if Crashlytics is unavailable
  }
}
