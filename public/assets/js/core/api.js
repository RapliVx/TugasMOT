import { appState, navigate, setFlash } from './state.js';

let csrfState = {
  name: 'csrf_tugasmot',
  hash: '',
  header: 'X-CSRF-TOKEN',
};

const responseCache = new Map();
const inflightRequests = new Map();
const CACHE_TTL_MS = 30_000;

function updateCsrf(csrf) {
  if (csrf && typeof csrf.hash === 'string' && csrf.hash !== '') {
    csrfState = {
      name: csrf.name || csrfState.name,
      hash: csrf.hash,
      header: csrf.header || csrfState.header,
    };
  }
}

export function getCachedResponse(url) {
  const entry = responseCache.get(url);
  if (!entry) return null;
  return {
    data: entry.data,
    isFresh: Date.now() - entry.timestamp < CACHE_TTL_MS,
  };
}

const INVALIDATE_GROUPS = [
  ['/api/admin/attendance', ['/api/admin/attendance', '/api/attendance', '/api/daily-journal', '/api/admin/monitor', '/api/admin/dashboard', '/api/admin/attendance/recap', '/api/audit', '/api/admin/audit', '/api/notifications']],
  ['/api/attendance', ['/api/attendance', '/api/admin/attendance', '/api/daily-journal', '/api/admin/monitor', '/api/admin/dashboard', '/api/admin/attendance/recap', '/api/audit', '/api/admin/audit', '/api/notifications']],
  ['/api/admin/monitor', ['/api/admin/monitor', '/api/tasks', '/api/daily-journal', '/api/admin/dashboard', '/api/audit', '/api/admin/audit', '/api/notifications']],
  ['/api/tasks', ['/api/tasks', '/api/admin/monitor', '/api/daily-journal', '/api/admin/dashboard', '/api/profile', '/api/audit', '/api/admin/audit', '/api/notifications']],
  ['/api/daily-journal', ['/api/daily-journal', '/api/notifications']],
  ['/api/admin/users', ['/api/admin/users', '/api/admin/monitor', '/api/admin/dashboard', '/api/profile', '/api/admin/attendance/recap', '/api/daily-journal', '/api/admin/attendance', '/api/audit', '/api/admin/audit', '/api/notifications']],
  ['/api/admin/announcements', ['/api/admin/announcements', '/api/announcements']],
  ['/api/announcements', ['/api/announcements', '/api/admin/announcements']],
  ['/api/admin/holidays', ['/api/admin/holidays', '/api/admin/attendance', '/api/attendance', '/api/admin/dashboard', '/api/admin/attendance/recap']],
  ['/api/admin/settings', ['/api/admin/settings', '/api/branding', '/api/admin/attendance', '/api/attendance', '/api/admin/dashboard', '/api/admin/attendance/recap']],
  ['/api/profile', ['/api/profile', '/api/tasks', '/api/daily-journal']],
];

function invalidateFor(url) {
  const path = String(url || '').split('?')[0];
  const group = INVALIDATE_GROUPS.find(([prefix]) => path.startsWith(prefix));
  if (!group) {
    invalidateApiCache();
    return;
  }
  group[1].forEach((prefix) => invalidateApiCache(prefix));
}

export function invalidateApiCache(prefix = '') {
  if (!prefix) {
    responseCache.clear();
    return;
  }
  for (const key of responseCache.keys()) {
    if (key.startsWith(prefix)) {
      responseCache.delete(key);
    }
  }
}

export async function refreshSession() {
  const response = await fetch('/api/session', {
    credentials: 'same-origin',
    headers: {
      Accept: 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
    },
  });
  const data = await response.json();
  updateCsrf(data.csrf);
  appState.authenticated = Boolean(data.authenticated);
  appState.user = data.user || null;
  appState.sessionLoaded = true;
  return data;
}

export async function apiRequest(url, options = {}, retriedCsrf = false) {
  const method = (options.method || 'GET').toUpperCase();
  const isGet = method === 'GET';

  if (isGet && !options.skipDedup && inflightRequests.has(url)) {
    return inflightRequests.get(url);
  }

  const run = async () => {
    const headers = new Headers(options.headers || {});
    headers.set('Accept', 'application/json');
    headers.set('X-Requested-With', 'XMLHttpRequest');

    let body = options.body;
    if (body && !(body instanceof FormData) && typeof body === 'object') {
      headers.set('Content-Type', 'application/json');
      body = JSON.stringify(body);
    }

    if (!isGet && method !== 'HEAD') {
      if (!csrfState.hash) {
        await refreshSession();
      }
      if (csrfState.hash) {
        headers.set(csrfState.header, csrfState.hash);
      }
    }

    const response = await fetch(url, {
      ...options,
      method,
      headers,
      body,
      credentials: 'same-origin',
    });

    let data = null;
    const contentType = response.headers.get('Content-Type') || '';
    if (contentType.includes('application/json')) {
      data = await response.json().catch(() => null);
    }

    if (data?.csrf) {
      updateCsrf(data.csrf);
    }

    if (response.status === 401 && data?.code === 'UNAUTHENTICATED') {
      appState.authenticated = false;
      appState.user = null;
      appState.sessionLoaded = true;
      invalidateApiCache();
      setFlash('error', data.message || 'Sesi Anda telah berakhir. Silakan masuk kembali.');
      await navigate('/login', { replace: true });
    }

    if (response.status === 403 && !retriedCsrf && typeof data?.code !== 'string') {
      await refreshSession();
      return apiRequest(url, options, true);
    }

    if (!response.ok) {
      const err = new Error(data?.message || `Permintaan gagal (${response.status})`);
      err.status = response.status;
      err.data = data;
      throw err;
    }

    if (!contentType.includes('application/json')) {
      const err = new Error('Respons server tidak valid. Muat ulang halaman lalu coba lagi.');
      err.status = response.status;
      throw err;
    }

    if (isGet && !options.noCache) {
      responseCache.set(url, { data, timestamp: Date.now() });
    } else if (!isGet && !options.skipCacheInvalidate) {
      invalidateFor(url);
    }

    return data;
  };

  if (isGet && !options.skipDedup) {
    const promise = run().finally(() => {
      inflightRequests.delete(url);
    });
    inflightRequests.set(url, promise);
    return promise;
  }

  return run();
}

export function prefetchApi(url) {
  const cached = getCachedResponse(url);
  if (cached?.isFresh) {
    return Promise.resolve(cached.data);
  }
  return apiRequest(url).catch(() => null);
}
