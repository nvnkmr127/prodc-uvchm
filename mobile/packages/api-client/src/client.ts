import { ApiError } from './error';

export interface ApiClientConfig {
  baseUrl: string;
  getToken?: () => Promise<string | null> | string | null;
  getStudentId?: () => Promise<number | string | null> | number | string | null;
  fetchFn?: typeof fetch;
}

export interface RequestOptions {
  headers?: Record<string, string>;
  signal?: AbortSignal;
}

interface Envelope<T> {
  success: boolean;
  data: T;
  error: {
    code: string;
    message: string;
    errors?: Record<string, string[]>;
  } | null;
  meta?: unknown;
}

export function createApiClient(config: ApiClientConfig) {
  const baseUrl = config.baseUrl.replace(/\/+$/, '');
  const fetchImpl = config.fetchFn ?? fetch;

  async function request<T>(
    method: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE',
    path: string,
    body?: unknown,
    options?: RequestOptions,
  ): Promise<T> {
    const url = `${baseUrl}${path.startsWith('/') ? path : `/${path}`}`;
    const headers: Record<string, string> = {
      Accept: 'application/json',
      ...options?.headers,
    };

    const token = await config.getToken?.();
    if (token) {
      headers['Authorization'] = `Bearer ${token}`;
    }

    const studentId = await config.getStudentId?.();
    if (studentId !== null && studentId !== undefined && studentId !== '') {
      headers['X-Student-Id'] = String(studentId);
    }

    let payload: BodyInit | undefined;
    if (body !== undefined) {
      if (typeof FormData !== 'undefined' && body instanceof FormData) {
        payload = body;
      } else {
        headers['Content-Type'] = 'application/json';
        payload = JSON.stringify(body);
      }
    }

    const maxAttempts = method === 'GET' ? 2 : 1;
    let lastError: unknown;

    for (let attempt = 1; attempt <= maxAttempts; attempt++) {
      try {
        const response = await fetchImpl(url, {
          method,
          headers,
          body: payload,
          signal: options?.signal,
        });

        let parsed: Envelope<T> | null = null;
        try {
          parsed = (await response.json()) as Envelope<T>;
        } catch {
          parsed = null;
        }

        if (!response.ok || !parsed || !parsed.success) {
          const code = parsed?.error?.code ?? 'HTTP_ERROR';
          const message =
            parsed?.error?.message ?? `Request failed with status ${response.status}`;
          throw new ApiError(code, message, response.status, parsed?.error?.errors);
        }

        return parsed.data;
      } catch (err) {
        if (err instanceof ApiError) {
          throw err;
        }
        lastError = err;
        if (attempt < maxAttempts) {
          continue;
        }
      }
    }

    const message = lastError instanceof Error ? lastError.message : 'Network request failed';
    throw new ApiError('NETWORK_ERROR', message, 0);
  }

  return {
    get: <T>(path: string, options?: RequestOptions) => request<T>('GET', path, undefined, options),
    post: <T>(path: string, body?: unknown, options?: RequestOptions) =>
      request<T>('POST', path, body, options),
    put: <T>(path: string, body?: unknown, options?: RequestOptions) =>
      request<T>('PUT', path, body, options),
    patch: <T>(path: string, body?: unknown, options?: RequestOptions) =>
      request<T>('PATCH', path, body, options),
    delete: <T>(path: string, body?: unknown, options?: RequestOptions) =>
      request<T>('DELETE', path, body, options),
  };
}
