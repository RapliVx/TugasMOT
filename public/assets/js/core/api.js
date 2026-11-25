let csrfState = {
  name: 'csrf_tugasmot',
  hash: '',
  header: 'X-CSRF-TOKEN',
};

export function updateCsrf(csrf) {
  if (csrf && typeof csrf.hash === 'string' && csrf.hash !== '') {
    csrfState = {
      name: csrf.name || csrfState.name,
      hash: csrf.hash,
      header: csrf.header || csrfState.header,
    };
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
  return data;
}

export async function apiRequest(url, options = {}, retriedCsrf = false) {
  const method = (options.method || 'GET').toUpperCase();
  const headers = new Headers(options.headers || {});
  headers.set('Accept', 'application/json');
  headers.set('X-Requested-With', 'XMLHttpRequest');

  let body = options.body;
  if (body && !(body instanceof FormData) && typeof body === 'object') {
    headers.set('Content-Type', 'application/json');
    body = JSON.stringify(body);
  }

  if (method !== 'GET' && method !== 'HEAD') {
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

  if (response.status === 403 && !retriedCsrf && (!data || !data.code)) {
    await refreshSession();
    return apiRequest(url, options, true);
  }

  if (!response.ok) {
    const err = new Error(data?.message || `Permintaan gagal (${response.status})`);
    err.status = response.status;
    err.data = data;
    throw err;
  }

  return data;
}
