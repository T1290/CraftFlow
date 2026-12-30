import { apiRequest } from './api-client.js';
import { VERIFIED_ENDPOINTS } from './endpoints.js';

// Paths are relative to frontend/pages/ (where index.html lives).
const ROLE_DASHBOARDS = {
  CUSTOMER: 'customer/dashboard.html',
  MANAGER: 'manager/dashboard.html',
  WORKER: 'worker/dashboard.html',
};

let cachedUser = null;
let pendingMe = null;

/** Fetch (and cache) the session user via /auth/me. Returns null when unauthenticated. */
export async function getCurrentUser({ fresh = false } = {}) {
  if (cachedUser && !fresh) return cachedUser;
  if (pendingMe && !fresh) return pendingMe;

  pendingMe = apiRequest(VERIFIED_ENDPOINTS.auth.me)
    .then((res) => {
      const user = res?.data?.user ?? res?.data ?? null;
      cachedUser = user;
      return user;
    })
    .catch((err) => {
      if (err?.status === 401 || err?.status === 403) {
        cachedUser = null;
        return null;
      }
      throw err;
    })
    .finally(() => { pendingMe = null; });

  return pendingMe;
}

export function setCurrentUser(user) {
  cachedUser = user || null;
}

/** Path relative to frontend/pages/ for a role's dashboard (null if unknown). */
export function dashboardPathForRole(role) {
  const key = String(role ?? '').toUpperCase();
  return ROLE_DASHBOARDS[key] || null;
}

/** Guard for dashboard pages (frontend/pages/<role>/dashboard.html). */
export async function requireAuth(expectedRole = null) {
  let user = null;
  try {
    user = await getCurrentUser();
  } catch {
    user = null;
  }

  if (!user) {
    window.location.replace('../index.html');
    return null;
  }

  const role = String(user.role || '').toUpperCase();
  if (expectedRole && role !== String(expectedRole).toUpperCase()) {
    const target = dashboardPathForRole(role);
    if (target) {
      window.location.replace(`../${target}`);
      return null;
    }
    window.location.replace('../index.html');
    return null;
  }

  return user;
}

export async function logout() {
  try {
    await apiRequest(VERIFIED_ENDPOINTS.auth.logout, { method: 'POST' });
  } catch {
    // Session may already be gone — still redirect.
  } finally {
    cachedUser = null;
    window.location.replace('../index.html');
  }
}
