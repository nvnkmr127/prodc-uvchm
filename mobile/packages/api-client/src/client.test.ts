import { describe, expect, it, vi } from 'vitest';
import { ApiError, createApiClient } from './index';

describe('createApiClient', () => {
  it('attaches bearer token and X-Student-Id and unwraps data', async () => {
    const fetchMock = vi.fn().mockResolvedValue(
      new Response(JSON.stringify({ success: true, data: { id: 42 }, error: null, meta: {} }), {
        status: 200,
      }),
    );

    const client = createApiClient({
      baseUrl: 'https://portal.uvchm.com/api/v1/',
      getToken: () => 'tok-123',
      getStudentId: () => 99,
      fetchFn: fetchMock,
    });

    const result = await client.get<{ id: number }>('/me');
    expect(result).toEqual({ id: 42 });

    const [url, init] = fetchMock.mock.calls[0] as [string, RequestInit];
    expect(url).toBe('https://portal.uvchm.com/api/v1/me');
    expect(init.headers).toMatchObject({
      Authorization: 'Bearer tok-123',
      'X-Student-Id': '99',
      Accept: 'application/json',
    });
  });

  it('throws typed ApiError when envelope indicates failure', async () => {
    const fetchMock = vi.fn().mockResolvedValue(
      new Response(
        JSON.stringify({
          success: false,
          data: null,
          error: {
            code: 'VALIDATION_FAILED',
            message: 'Invalid input',
            errors: { mobile: ['Required'] },
          },
          meta: null,
        }),
        { status: 422 },
      ),
    );

    const client = createApiClient({
      baseUrl: 'https://portal.uvchm.com/api/v1',
      fetchFn: fetchMock,
    });

    await expect(client.post('/auth/student/request-otp', {})).rejects.toMatchObject({
      name: 'ApiError',
      code: 'VALIDATION_FAILED',
      status: 422,
      errors: { mobile: ['Required'] },
    });
  });

  it('retries once on network error for GETs only', async () => {
    const getMock = vi
      .fn()
      .mockRejectedValueOnce(new TypeError('Failed to fetch'))
      .mockResolvedValueOnce(
        new Response(JSON.stringify({ success: true, data: { ok: true }, error: null }), {
          status: 200,
        }),
      );

    const getClient = createApiClient({ baseUrl: 'https://example.test/api/v1', fetchFn: getMock });
    await expect(getClient.get('/health')).resolves.toEqual({ ok: true });
    expect(getMock).toHaveBeenCalledTimes(2);

    const postMock = vi.fn().mockRejectedValue(new TypeError('Failed to fetch'));
    const postClient = createApiClient({
      baseUrl: 'https://example.test/api/v1',
      fetchFn: postMock,
    });
    await expect(postClient.post('/auth/logout')).rejects.toBeInstanceOf(ApiError);
    expect(postMock).toHaveBeenCalledTimes(1);
  });
});
