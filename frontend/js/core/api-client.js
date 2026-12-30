// Shared API client — session-authenticated fetch wrapper.
// Base URL is derived from this module's own location so every page depth
// (pages/, pages/customer/, ...) resolves the same backend front controller.

function resolveApiBase() {
  // Allow explicit configuration for decoupled Render Static Site deployments.
  if (typeof window !== 'undefined' && typeof window.CRAFTFLOW_API_BASE === 'string' && window.CRAFTFLOW_API_BASE.trim()) {
    return window.CRAFTFLOW_API_BASE.trim().replace(/\/$/, '');
  }
  if (typeof document !== 'undefined') {
    const meta = document.querySelector('meta[name="craftflow-api-base"]')?.getAttribute('content');
    if (meta && meta.trim()) {
      return meta.trim().replace(/\/$/, '');
    }
  }
  // Local / same-origin fallback: frontend/js/core/api-client.js -> project root is three levels up.
  const base = new URL('../../../backend/index.php/api/', import.meta.url);
  return base.toString().replace(/\/$/, '');
}

const API_BASE = resolveApiBase();

export function getApiBase() {
  return API_BASE;
}

/**
 * @param {string} endpoint  path relative to /api, e.g. '/appointments' or 'appointments'
 * @param {object} options   { method, body (object -> JSON), params (query), headers }
 */
export async function apiRequest(endpoint, options = {}) {
  const { body, params, headers = {} } = options;

  // Default to POST when a body is supplied; GET/HEAD never carry a body.
  const method = (options.method || (body !== undefined ? 'POST' : 'GET')).toUpperCase();
  const requestBody = (method === 'GET' || method === 'HEAD') ? undefined : body;

  let url = `${API_BASE}${endpoint.startsWith('/') ? endpoint : `/${endpoint}`}`;
  if (params && typeof params === 'object') {
    const qs = new URLSearchParams();
    for (const [k, v] of Object.entries(params)) {
      if (v !== undefined && v !== null && v !== '') qs.set(k, String(v));
    }
    const s = qs.toString();
    if (s) url += (url.includes('?') ? '&' : '?') + s;
  }

  const response = await fetch(url, {
    method,
    credentials: 'include',
    cache: 'no-store',
    headers: {
      Accept: 'application/json',
      ...(requestBody !== undefined ? { 'Content-Type': 'application/json' } : {}),
      ...headers,
    },
    body: requestBody !== undefined ? JSON.stringify(requestBody) : undefined,
  });

  let result;
  try {
    result = await response.json();
  } catch {
    throw new ApiError(`The server returned an invalid response (${response.status}).`, response.status);
  }

  if (!response.ok || result?.success === false) {
    const err = new ApiError(
      result?.message || `Request failed (${response.status}).`,
      response.status,
      result?.errors || null
    );
    throw err;
  }
  return result;
}

export class ApiError extends Error {
  constructor(message, status = 0, errors = null) {
    super(message);
    this.name = 'ApiError';
    this.status = status;
    this.errors = errors;
  }
}
