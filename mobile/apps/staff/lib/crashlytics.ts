import crashlytics from '@react-native-firebase/crashlytics';

export async function initCrashlytics(): Promise<void> {
  try {
    await crashlytics().setCrashlyticsCollectionEnabled(true);
  } catch {
    // Ignore when Firebase native config is not present
  }
}
