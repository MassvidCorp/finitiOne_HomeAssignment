import type { ErrorCode, ErrorEnvelope } from './types';

/** Every non-2xx response becomes one of these, built from the error envelope. */
export class ApiError extends Error {
  readonly status: number;
  readonly code: ErrorCode;
  readonly details: Record<string, unknown>;
  readonly requestId: string | null;

  constructor(
    status: number,
    code: ErrorCode,
    message: string,
    details: Record<string, unknown>,
    requestId: string | null,
  ) {
    super(message);
    this.name = 'ApiError';
    this.status = status;
    this.code = code;
    this.details = details;
    this.requestId = requestId;
  }
}

export interface RequestOptions {
  method?: 'GET' | 'POST';
  body?: unknown;
  headers?: Record<string, string>;
  signal?: AbortSignal;
}

const baseUrl = import.meta.env.VITE_API_URL || '/api';
// Sanctum serves the CSRF cookie beside the API, outside /api.
const csrfUrl = `${baseUrl.replace(/\/api$/, '')}/sanctum/csrf-cookie`;

/**
 * Base URL, JSON + X-Api-Key headers, the session cookie and its CSRF token, envelope → ApiError.
 * The only place that calls fetch.
 */
export async function apiFetch<T>(path: string, options: RequestOptions = {}): Promise<T> {
  const method = options.method ?? 'GET';
  if (method !== 'GET') await ensureCsrfCookie();

  let response = await send(path, method, options);
  if (response.status === 419) {
    // The session (and with it the token) expired: fetch a fresh token and try once more.
    await refreshCsrfCookie();
    response = await send(path, method, options);
  }
  const body: unknown = await response.json().catch(() => null);

  if (!response.ok) throw toApiError(response.status, body);

  return body as T;
}

function send(path: string, method: string, options: RequestOptions): Promise<Response> {
  const headers: Record<string, string> = {
    Accept: 'application/json',
    'X-Api-Key': import.meta.env.VITE_API_KEY,
    ...options.headers,
  };
  const token = readXsrfToken();
  if (method !== 'GET' && token !== null) headers['X-XSRF-TOKEN'] = token;

  // credentials: the session cookie is httpOnly, so the browser sends it and scripts never see it.
  const init: RequestInit = { method, headers, credentials: 'include' };
  if (options.body !== undefined) {
    headers['Content-Type'] = 'application/json';
    init.body = JSON.stringify(options.body);
  }
  if (options.signal) init.signal = options.signal;

  return fetch(`${baseUrl}${path}`, init);
}

/** Laravel's XSRF-TOKEN cookie is readable on purpose: echoing it proves the request is same-site. */
function readXsrfToken(): string | null {
  const match = /(?:^|;\s*)XSRF-TOKEN=([^;]*)/.exec(document.cookie);
  return match?.[1] ? decodeURIComponent(match[1]) : null;
}

let csrfRequest: Promise<void> | null = null;

/** One shared request, however many writes start at once before the cookie exists. */
function ensureCsrfCookie(): Promise<void> {
  if (readXsrfToken() !== null) return Promise.resolve();
  return refreshCsrfCookie();
}

function refreshCsrfCookie(): Promise<void> {
  csrfRequest ??= fetch(csrfUrl, { credentials: 'include', headers: { Accept: 'application/json' } })
    .then(() => undefined)
    .finally(() => {
      csrfRequest = null;
    });
  return csrfRequest;
}

function toApiError(status: number, body: unknown): ApiError {
  if (isEnvelope(body)) {
    const { code, message, details } = body.error;
    return new ApiError(status, code, message, details ?? {}, body.request_id);
  }
  return new ApiError(status, 'INTERNAL_ERROR', `The server answered ${String(status)}.`, {}, null);
}

function isEnvelope(body: unknown): body is ErrorEnvelope {
  return (
    typeof body === 'object' &&
    body !== null &&
    'error' in body &&
    typeof body.error === 'object' &&
    body.error !== null &&
    'code' in body.error &&
    'message' in body.error
  );
}
