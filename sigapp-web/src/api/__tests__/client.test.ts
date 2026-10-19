import { describe, it, expect, beforeEach } from 'vitest';
import { http, HttpResponse } from 'msw';
import { server } from '@/test/server';
import {
  apiClient,
  UnauthorizedError,
  ForbiddenError,
  ConflictError,
  GoneError,
  ValidationError,
  TooManyRequestsError,
  NetworkError,
} from '../client';
import { setToken, getToken } from '@/lib/auth';

describe('apiClient', () => {
  beforeEach(() => {
    sessionStorage.clear();
  });

  it('mengirim header Accept dan Authorization saat token tersedia', async () => {
    setToken('token-sintetis-123');

    server.use(
      http.get('*/test-headers', ({ request }) => {
        expect(request.headers.get('accept')).toBe('application/json');
        expect(request.headers.get('authorization')).toBe('Bearer token-sintetis-123');
        return HttpResponse.json({ success: true });
      })
    );

    const data = await apiClient.get<{ success: boolean }>('/test-headers');
    expect(data.success).toBe(true);
  });

  it('memetakan status 401 ke UnauthorizedError dan membersihkan token dari sessionStorage', async () => {
    setToken('token-akan-dihapus');
    expect(getToken()).toBe('token-akan-dihapus');

    server.use(
      http.get('*/test-401', () => {
        return HttpResponse.json(
          { message: 'Unauthenticated.' },
          { status: 401 }
        );
      })
    );

    await expect(apiClient.get('/test-401')).rejects.toThrow(UnauthorizedError);
    expect(getToken()).toBeNull();
  });

  it('memetakan status 403 ke ForbiddenError', async () => {
    server.use(
      http.get('*/test-403', () => {
        return HttpResponse.json(
          { message: 'Akses ditolak.' },
          { status: 403 }
        );
      })
    );

    await expect(apiClient.get('/test-403')).rejects.toThrow(ForbiddenError);
  });

  it('memetakan status 409 ke ConflictError', async () => {
    server.use(
      http.patch('*/test-409', () => {
        return HttpResponse.json(
          { message: 'Data sudah diubah pengguna lain.' },
          { status: 409 }
        );
      })
    );

    await expect(apiClient.patch('/test-409', {})).rejects.toThrow(ConflictError);
  });

  it('memetakan status 410 ke GoneError', async () => {
    server.use(
      http.post('*/test-410', () => {
        return HttpResponse.json(
          { message: 'Pratinjau import telah kedaluwarsa.' },
          { status: 410 }
        );
      })
    );

    await expect(apiClient.post('/test-410', {})).rejects.toThrow(GoneError);
  });

  it('memetakan status 422 ke ValidationError beserta message dan field errors', async () => {
    server.use(
      http.post('*/test-422', () => {
        return HttpResponse.json(
          {
            message: 'Data tidak valid.',
            errors: {
              username: ['Username wajib diisi.'],
            },
          },
          { status: 422 }
        );
      })
    );

    try {
      await apiClient.post('/test-422', {});
      expect.fail('Seharusnya melempar ValidationError');
    } catch (err) {
      expect(err).toBeInstanceOf(ValidationError);
      const valErr = err as ValidationError;
      expect(valErr.status).toBe(422);
      expect(valErr.message).toBe('Data tidak valid.');
      expect(valErr.errors).toEqual({
        username: ['Username wajib diisi.'],
      });
    }
  });

  it('memetakan status 429 ke TooManyRequestsError', async () => {
    server.use(
      http.post('*/test-429', () => {
        return HttpResponse.json(
          { message: 'Terlalu banyak percobaan.' },
          { status: 429 }
        );
      })
    );

    await expect(apiClient.post('/test-429', {})).rejects.toThrow(
      TooManyRequestsError
    );
  });

  it('memetakan kegagalan jaringan fetch ke NetworkError', async () => {
    server.use(
      http.get('*/test-network-error', () => {
        return HttpResponse.error();
      })
    );

    await expect(apiClient.get('/test-network-error')).rejects.toThrow(
      NetworkError
    );
  });
});
