import { clearAuthSession, getToken } from '@/lib/auth';

export class ApiError extends Error {
  status: number;
  errors?: Record<string, string[]>;
  data?: Record<string, unknown>;

  constructor(
    status: number,
    message: string,
    errors?: Record<string, string[]>,
    data?: Record<string, unknown>
  ) {
    super(message);
    this.name = 'ApiError';
    this.status = status;
    this.errors = errors;
    this.data = data;
  }
}

export class UnauthorizedError extends ApiError {
  constructor(
    message = 'Sesi telah berakhir atau tidak terautentikasi.',
    errors?: Record<string, string[]>
  ) {
    super(401, message, errors);
    this.name = 'UnauthorizedError';
  }
}

export class ForbiddenError extends ApiError {
  constructor(
    message = 'Anda tidak memiliki hak akses ke sumber daya ini.',
    errors?: Record<string, string[]>
  ) {
    super(403, message, errors);
    this.name = 'ForbiddenError';
  }
}

export class ConflictError extends ApiError {
  constructor(
    message = 'Terjadi konflik data atau versi.',
    errors?: Record<string, string[]>
  ) {
    super(409, message, errors);
    this.name = 'ConflictError';
  }
}

export class GoneError extends ApiError {
  constructor(
    message = 'Pratinjau import telah kedaluwarsa.',
    errors?: Record<string, string[]>
  ) {
    super(410, message, errors);
    this.name = 'GoneError';
  }
}

export class ValidationError extends ApiError {
  override errors: Record<string, string[]>;

  constructor(
    message = 'Data yang diberikan tidak valid.',
    errors: Record<string, string[]> = {},
    data?: Record<string, unknown>
  ) {
    super(422, message, errors, data);
    this.name = 'ValidationError';
    this.errors = errors;
  }
}

export class TooManyRequestsError extends ApiError {
  constructor(
    message = 'Terlalu banyak percobaan. Silakan tunggu beberapa saat.',
    errors?: Record<string, string[]>
  ) {
    super(429, message, errors);
    this.name = 'TooManyRequestsError';
  }
}

export class NetworkError extends Error {
  constructor(
    message = 'Koneksi jaringan terputus. Pastikan perangkat Anda terhubung ke jaringan internal RS.'
  ) {
    super(message);
    this.name = 'NetworkError';
  }
}

export const getBaseUrl = (): string => {
  const url = import.meta.env.VITE_API_URL || 'http://localhost:8000/api';
  return url.replace(/\/+$/, '');
};

export interface RequestOptions extends Omit<RequestInit, 'body'> {
  body?: unknown;
}

export const request = async <T>(
  endpoint: string,
  options: RequestOptions = {}
): Promise<T> => {
  const baseUrl = getBaseUrl();
  const cleanEndpoint = endpoint.startsWith('/') ? endpoint : `/${endpoint}`;
  const url = `${baseUrl}${cleanEndpoint}`;

  const headers = new Headers(options.headers);
  headers.set('Accept', 'application/json');

  const token = getToken();
  if (token) {
    headers.set('Authorization', `Bearer ${token}`);
  }

  let body: BodyInit | undefined;
  if (options.body !== undefined) {
    if (options.body instanceof FormData || typeof options.body === 'string') {
      body = options.body;
    } else {
      headers.set('Content-Type', 'application/json');
      body = JSON.stringify(options.body);
    }
  }

  let response: Response;
  try {
    response = await fetch(url, {
      ...options,
      headers,
      body,
    });
  } catch (err: unknown) {
    if (err instanceof TypeError || (err as Error)?.name === 'TypeError') {
      throw new NetworkError();
    }
    throw err;
  }

  if (!response.ok) {
    let message = `Permintaan gagal dengan status ${response.status}.`;
    let errors: Record<string, string[]> | undefined;
    let errorData: Record<string, unknown> | undefined;

    try {
      errorData = (await response.json()) as Record<string, unknown>;
      if (errorData) {
        if (typeof errorData.message === 'string') {
          message = errorData.message;
        }
        if (errorData.errors && typeof errorData.errors === 'object') {
          errors = errorData.errors as Record<string, string[]>;
        }
      }
    } catch {
      // response is not json
    }

    if (response.status === 401) {
      clearAuthSession();
      if (
        typeof window !== 'undefined' &&
        window.location.pathname !== '/login' &&
        (typeof process === 'undefined' || process.env.NODE_ENV !== 'test')
      ) {
        window.location.href = '/login';
      }
      throw new UnauthorizedError(message, errors);
    }

    if (response.status === 403) {
      throw new ForbiddenError(message, errors);
    }

    if (response.status === 409) {
      throw new ConflictError(message, errors);
    }

    if (response.status === 410) {
      throw new GoneError(message, errors);
    }

    if (response.status === 422) {
      throw new ValidationError(message, errors || {}, errorData);
    }

    if (response.status === 429) {
      throw new TooManyRequestsError(message, errors);
    }

    throw new ApiError(response.status, message, errors, errorData);
  }

  // If 204 No Content
  if (response.status === 204) {
    return {} as T;
  }

  const contentType = response.headers.get('content-type');
  if (contentType && contentType.includes('application/json')) {
    return (await response.json()) as T;
  }

  return (await response.text()) as unknown as T;
};

export const apiClient = {
  get: <T>(endpoint: string, options?: RequestOptions) =>
    request<T>(endpoint, { ...options, method: 'GET' }),
  post: <T>(endpoint: string, body?: unknown, options?: RequestOptions) =>
    request<T>(endpoint, { ...options, method: 'POST', body }),
  patch: <T>(endpoint: string, body?: unknown, options?: RequestOptions) =>
    request<T>(endpoint, { ...options, method: 'PATCH', body }),
  delete: <T>(endpoint: string, body?: unknown, options?: RequestOptions) =>
    request<T>(endpoint, { ...options, method: 'DELETE', body }),
  download: async (
    endpoint: string,
    options?: RequestOptions
  ): Promise<{ blob: Blob; filename: string }> => {
    const baseUrl = getBaseUrl();
    const cleanEndpoint = endpoint.startsWith('/') ? endpoint : `/${endpoint}`;
    const url = `${baseUrl}${cleanEndpoint}`;

    const headers = new Headers(options?.headers);
    const token = getToken();
    if (token) {
      headers.set('Authorization', `Bearer ${token}`);
    }

    let body: BodyInit | undefined;
    if (options?.body !== undefined) {
      if (options.body instanceof FormData || typeof options.body === 'string') {
        body = options.body;
      } else {
        headers.set('Content-Type', 'application/json');
        body = JSON.stringify(options.body);
      }
    }

    const { body: _ignoredBody, ...restOptions } = options || {};

    let response: Response;
    try {
      response = await fetch(url, {
        ...restOptions,
        method: options?.method || 'GET',
        headers,
        body,
      });
    } catch (err: unknown) {
      if (err instanceof TypeError || (err as Error)?.name === 'TypeError') {
        throw new NetworkError();
      }
      throw err;
    }

    if (!response.ok) {
      let message = 'Gagal mengunduh file.';
      let errors: Record<string, string[]> | undefined;
      try {
        const errorData = await response.json();
        if (errorData?.message) message = errorData.message;
        if (errorData?.errors) errors = errorData.errors;
      } catch {
        // response is not json
      }

      if (response.status === 422) {
        throw new ValidationError(message, errors || {});
      }
      if (response.status === 401) {
        clearAuthSession();
        throw new UnauthorizedError(message, errors);
      }
      throw new ApiError(response.status, message, errors);
    }

    let filename = 'kunjungan_export.xlsx';
    const disposition = response.headers.get('content-disposition');
    if (disposition) {
      const match = disposition.match(/filename[^;=\n]*=((['"]).*?\2|[^;\n]*)/);
      if (match && match[1]) {
        filename = match[1].replace(/['"]/g, '').trim();
      }
    }

    const blob = await response.blob();
    return { blob, filename };
  },
  request,
};
