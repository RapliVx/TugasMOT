import { refreshSession } from './core/api.js';
import { initDevHotReload } from './core/dev-reload.js';
import { initMaterialComponents } from './core/material.js';
import { preloadForRole } from './core/preload.js';
import { initPwa } from './core/pwa.js';
import { appState } from './core/state.js';
import { homeForRole, isCoordinator, isStaff, isStudent, isTeacher } from './core/access.js';
import { renderJournalPage } from '../../modules/journal/page.js';
import { preloadTemplates } from './core/templates.js';
import { initShellActions } from './shared/shell.js';
import { destroyAllCharts } from './shared/charts.js';
import { initThemeToggleDelegation } from './shared/theme.js';
import { renderAdminMonitorPage } from '../../modules/admin-monitor/page.js';
import { renderAdminExportPage } from '../../modules/admin-export/page.js';
import { renderAdminDashboardPage } from '../../modules/admin-dashboard/page.js';
import { renderAdminUsersPage } from '../../modules/admin-users/page.js';
import { renderAdminRecapPage } from '../../modules/admin-recap/page.js';
import { renderAdminAuditPage } from '../../modules/admin-audit/page.js';
import { renderAdminSettingsPage } from '../../modules/admin-settings/page.js';
import { renderAnnouncementsPage } from '../../modules/announcements/page.js';
import { renderErrorPage } from '../../modules/error/page.js';
import { renderLoginPage } from '../../modules/login/page.js';
import { renderProfilePage } from '../../modules/profile/page.js';
import { renderTaskFormPage } from '../../modules/task-form/page.js';
import { renderTasksPage } from '../../modules/tasks/page.js';
import { renderAttendancePage } from '../../modules/attendance/page.js';
import { renderAdminAttendancePage } from '../../modules/admin-attendance/page.js';
import { renderVisitsPage } from '../../modules/visits/page.js';
import { renderVisitFormPage } from '../../modules/visit-form/page.js';

let currentOwnerRole = null;

function closePanelDialogs(panel) {
  panel.querySelectorAll('m-dialog[open]').forEach((dialog) => {
    if (typeof dialog.close === 'function') dialog.close();
    else dialog.removeAttribute('open');
  });
}

function closeDetachedDialogs() {
  document.querySelectorAll('body > m-dialog[open]').forEach((dialog) => {
    if (typeof dialog.close === 'function') dialog.close();
    else dialog.removeAttribute('open');
  });
}

function activatePanel(panelKey) {
  const pageSlot = document.getElementById('page-slot');
  const ownerRole = appState.authenticated
    ? `${appState.user?.id || ''}:${appState.user?.role || 'guest'}:${isCoordinator()}`
    : 'guest';

  closeDetachedDialogs();

  if (currentOwnerRole !== ownerRole) {
    currentOwnerRole = ownerRole;
    closePanelDialogs(pageSlot);
    destroyAllCharts();
    pageSlot.replaceChildren();
  }

  let targetPanel = null;
  for (const child of pageSlot.children) {
    const key = child.getAttribute('data-tab-panel');
    const isTarget = key === panelKey;
    if (!isTarget) closePanelDialogs(child);
    child.hidden = !isTarget;
    if (isTarget) {
      targetPanel = child;
    }
  }

  if (!targetPanel) {
    targetPanel = document.createElement('section');
    targetPanel.className = 'tab-panel';
    targetPanel.setAttribute('data-tab-panel', panelKey);
    pageSlot.appendChild(targetPanel);
  }

  return targetPanel;
}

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

  if (!appState.sessionLoaded) {
    try {
      preloadTemplates([
        'components/topbar.html',
        'components/app-nav.html',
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
    const dest = isAuth ? homeForRole(role) : '/login';
    return routeTo(dest, { replace: true, push: true });
  }

  if (path === '/login') {
    if (isAuth) {
      const dest = homeForRole(role);
      return routeTo(dest, { replace: true, push: true });
    }
    return renderLoginPage(activatePanel('login'), url);
  }

  if (!isAuth) {
    return routeTo('/login', { replace: true, push: true });
  }

  if (path === '/attendance' || path === '/admin/attendance') {
    const admin = path.startsWith('/admin/');
    if (admin ? !isStaff(role) : !isStudent(role)) {
      return renderErrorPage(activatePanel('error'), { status: 403, title: 'Akses Ditolak (403)', body: 'Halaman absensi ini tidak tersedia untuk peran akun Anda.' });
    }
    return admin ? renderAdminAttendancePage(activatePanel('admin-attendance'), url) : renderAttendancePage(activatePanel('attendance'), url);
  }

  if (path === '/visits') {
    if (!isStaff(role)) {
      return renderErrorPage(activatePanel('error'), { status: 403, title: 'Akses Ditolak (403)', body: 'Halaman kunjungan PKL hanya tersedia untuk guru dan pembimbing PKL.' });
    }
    return renderVisitsPage(activatePanel('visits'), url);
  }

  if (path === '/visits/create') {
    if (!isTeacher(role)) {
      return renderErrorPage(activatePanel('error'), { status: 403, title: 'Akses Ditolak (403)', body: 'Hanya guru pembimbing yang dapat menerbitkan kunjungan PKL.' });
    }
    return renderVisitFormPage(activatePanel('visit-form'), null);
  }

  const visitEditMatch = path.match(/^\/visits\/edit\/(\d+)$/);
  if (visitEditMatch) {
    if (!isTeacher(role)) {
      return renderErrorPage(activatePanel('error'), { status: 403, title: 'Akses Ditolak (403)', body: 'Hanya guru pembimbing yang dapat mengubah kunjungan PKL.' });
    }
    return renderVisitFormPage(activatePanel('visit-form'), Number(visitEditMatch[1]));
  }

  if (path === '/journal' || path === '/daily-journal') {
    // Legacy /daily-journal is redirected server-side; keep canonicalization for in-app/SPA navigation.
    if (path === '/daily-journal') {
      window.history.replaceState({}, '', '/journal' + url.search);
    }
    return renderJournalPage(activatePanel('journal'), url);
  }

  if (path === '/profile') {
    return renderProfilePage(activatePanel('profile'));
  }

  if (path === '/audit') {
    return renderAdminAuditPage(activatePanel('audit'), url);
  }

  if (path === '/tasks') {
    if (!isStudent(role)) {
      return renderErrorPage(activatePanel('error'), {
        status: 403,
        title: 'Akses Ditolak (403)',
        body: 'Halaman ini hanya tersedia untuk akun siswa.',
      });
    }
    return renderTasksPage(activatePanel('tasks'), url);
  }

  if (path === '/tasks/create') {
    if (!isStudent(role)) {
      return renderErrorPage(activatePanel('error'), {
        status: 403,
        title: 'Akses Ditolak (403)',
        body: 'Halaman ini hanya tersedia untuk akun siswa.',
      });
    }
    return renderTaskFormPage(activatePanel('task-form'), null);
  }

  const editMatch = path.match(/^\/tasks\/edit\/(\d+)$/);
  if (editMatch) {
    if (!isStudent(role)) {
      return renderErrorPage(activatePanel('error'), {
        status: 403,
        title: 'Akses Ditolak (403)',
        body: 'Halaman ini hanya tersedia untuk akun siswa.',
      });
    }
    return renderTaskFormPage(activatePanel('task-form'), Number(editMatch[1]));
  }

  if (path === '/admin/dashboard' || path === '/admin/monitor' || path === '/admin/export'
    || path === '/admin/users' || path === '/admin/recap' || path === '/admin/audit' || path === '/admin/settings') {
    if (!isStaff(role) || (['/admin/users', '/admin/settings'].includes(path) && !isCoordinator())) {
      return renderErrorPage(activatePanel('error'), {
        status: 403,
        title: 'Akses Ditolak (403)',
        body: 'Halaman ini hanya tersedia untuk akun pembimbing atau koordinator.',
      });
    }
    switch (path) {
      case '/admin/export':
        return renderAdminExportPage(activatePanel('admin-export'), url);
      case '/admin/dashboard':
        return renderAdminDashboardPage(activatePanel('admin-dashboard'), url);
      case '/admin/users':
        return renderAdminUsersPage(activatePanel('admin-users'), url);
      case '/admin/recap':
        return renderAdminRecapPage(activatePanel('admin-recap'), url);
      case '/admin/audit':
        return renderAdminAuditPage(activatePanel('admin-audit'), url);
      case '/admin/settings':
        return renderAdminSettingsPage(activatePanel('admin-settings'), url);
      default:
        return renderAdminMonitorPage(activatePanel('admin-monitor'), url);
    }
  }

  if (path === '/announcements') {
    return renderAnnouncementsPage(activatePanel('announcements'), url);
  }

  return renderErrorPage(activatePanel('error'), {
    status: 404,
    title: 'Halaman Tidak Ditemukan (404)',
    body: 'Halaman yang Anda cari tidak tersedia.',
  });
}

appState.navigator = (href, opts) => routeTo(href, { ...opts, push: true });

initMaterialComponents();
initThemeToggleDelegation();
initShellActions();
initPwa();
initDevHotReload();

document.addEventListener('click', (event) => {
  if (!(event.target instanceof Element)) return;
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
