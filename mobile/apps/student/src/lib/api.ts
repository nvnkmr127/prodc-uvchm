import { createApiClient } from '@uvchm/api-client';
import { tokenStorage } from './storage';

const baseUrl = import.meta.env.VITE_API_BASE_URL ?? 'https://portal.uvchm.com/api/v1';

export const api = createApiClient({
  baseUrl,
  getToken: () => tokenStorage.getToken(),
  getStudentId: () => tokenStorage.getStudentId(),
});
