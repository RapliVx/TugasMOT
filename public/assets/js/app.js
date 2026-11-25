import { refreshSession } from './core/api.js';
import { initDevHotReload } from './core/dev-reload.js';
import { initMaterialComponents } from './core/material.js';
import { preloadForRole } from './core/preload.js';
import { appState } from './core/state.js';
import { preloadTemplates } from './core/templates.js';
import { initShellActions } from './modules/shell.js';
import { initThemeToggleDelegation } from './modules/theme.js';
import { renderAdminMonitorPage } from './pages/admin-monitor.js';
import { renderErrorPage } from './pages/error.js';
import { renderLoginPage } from './pages/login.js';
import { renderProfilePage } from './pages/profile.js';
import { renderTaskFormPage } from './pages/task-form.js';
import { renderTasksPage } from './pages/tasks.js';

async function routeTo(href, { replace = false, push = true } = {}) {
  const url = new URL(href, window.location.origin);

  if (push) {
    const target = url.pathname + url.search;
    if (replace) {
      window.history.replaceState({}, '', target);
    } else if (target !== window.location.pathname + window.location.search) {
      window.history.pushState({}, '', target);
    }
  }

  document.getElementById('app-fab-slot').replaceChildren();
  document.getElementById('app-dialogs-slot').replaceChildren();

  if (!appState.sessionLoaded) {
    try {
      preloadTemplates([
        'components/topbar.html',
        'components/bottom-nav.html',
        'components/page-intro.html',
        'components/alert-banner.html',
      ]);
      const session = await refreshSession();
      preloadForRole(session.authenticated ? session.user?.role : 'guest');
    } catch {
      appState.authenticated = false;
      appState.user = null;
      appState.sessionLoaded = true;
    }
  }

  const path = url.pathname;
  const isAuth = appState.authenticated && appState.user;
  const role = appState.user?.role || '';

  if (path === '/' || path === '/app.html') {
    const dest = isAuth ? (role === 'admin' ? '/admin/monitor' : '/tasks') : '/login';
    return routeTo(dest, { replace: true, push: true });
  }

  if (path === '/login') {
    if (isAuth) {
      const dest = role === 'admin' ? '/admin/monitor' : '/tasks';
      return routeTo(dest, { replace: true, push: true });
    }
    return renderLoginPage(url);
  }

  if (!isAuth) {
    return routeTo('/login', { replace: true, push: true });
  }

  if (path === '/profile') {
    return renderProfilePage();
  }

  if (path === '/tasks') {
    if (role !== 'user') {
      return renderErrorPage({
        status: 403,
        title: 'Akses Ditolak (403)',
        body: 'Halaman ini hanya tersedia untuk akun anggota.',
      });
    }
    return renderTasksPage(url);
  }

  if (path === '/tasks/create') {
    if (role !== 'user') {
      return renderErrorPage({
        status: 403,
        title: 'Akses Ditolak (403)',
        body: 'Halaman ini hanya tersedia untuk akun anggota.',
      });
    }
    return renderTaskFormPage(null);
  }

  const editMatch = path.match(/^\/tasks\/edit\/(\d+)$/);
  if (editMatch) {
    if (role !== 'user') {
      return renderErrorPage({
        status: 403,
        title: 'Akses Ditolak (403)',
        body: 'Halaman ini hanya tersedia untuk akun anggota.',
      });
    }
    return renderTaskFormPage(Number(editMatch[1]));
  }

  if (path === '/admin/monitor') {
    if (role !== 'admin') {
      return renderErrorPage({
        status: 403,
        title: 'Akses Ditolak (403)',
        body: 'Halaman ini hanya tersedia untuk akun pengurus.',
      });
    }
    return renderAdminMonitorPage(url);
  }

  return renderErrorPage({
    status: 404,
    title: 'Halaman Tidak Ditemukan (404)',
    body: 'Halaman yang Anda cari tidak tersedia.',
  });
}

appState.navigator = (href, opts) => routeTo(href, { ...opts, push: true });

initMaterialComponents();
initThemeToggleDelegation();
initShellActions();
initDevHotReload();

document.addEventListener('click', (event) => {
  const link = event.target.closest('a[data-link]');
  if (!link) return;
  if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || link.target === '_blank') return;

  const href = link.getAttribute('href');
  if (!href || (href.startsWith('http') && new URL(href).origin !== window.location.origin)) return;

  event.preventDefault();
  routeTo(href, { push: true });
});

window.addEventListener('popstate', () => {
  routeTo(window.location.href, { push: false });
});

routeTo(window.location.href, { push: false });
