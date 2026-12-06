import { createApiClient } from '@uvchm/api-client';
import { staffStorage } from './storage';

const baseUrl = process.env.EXPO_PUBLIC_API_BASE_URL ?? 'https://portal.uvchm.com/api/v1';

export const api = createApiClient({
  baseUrl,
  getToken: () => staffStorage.getToken(),
});
