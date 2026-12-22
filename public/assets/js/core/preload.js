import { prefetchApi } from './api.js';
import { preloadTemplates } from './templates.js';

const SHARED_TEMPLATES = [
  'components/topbar.html',
  'components/app-nav.html',
  'components/alert-banner.html',
  'components/page-intro.html',
  'components/status-tile.html',
  'components/empty-state.html',
  'components/task-card.html',
  'components/delete-dialog.html',
  'components/profile-info-row.html',
  'modules/profile/page.html',
  'modules/error/page.html',
];

const USER_TEMPLATES = [
  'modules/attendance/page.html',
  'modules/tasks/page.html',
  'modules/task-form/page.html',
  'components/fab-create.html',
];

const ADMIN_TEMPLATES = [
  'modules/admin-export/page.html',
  'modules/admin-attendance/page.html',
  'modules/admin-monitor/page.html',
  'components/kpi-card.html',
  'components/filter-dialog.html',
  'components/verify-dialog.html',
];

export function preloadForRole(role) {
  if (role === 'admin') {
    preloadTemplates([...SHARED_TEMPLATES, ...ADMIN_TEMPLATES]);
    prefetchApi('/api/admin/monitor');
    prefetchApi('/api/profile');
    return;
  }

  if (role === 'user') {
    preloadTemplates([...SHARED_TEMPLATES, ...USER_TEMPLATES]);
    prefetchApi('/api/tasks');
    prefetchApi('/api/profile');
    return;
  }

  preloadTemplates(['components/topbar.html', 'components/alert-banner.html', 'modules/login/page.html']);
}

export function prefetchRoute(href) {
  if (!href) return;
  const path = new URL(href, window.location.origin).pathname;

  if (path === '/attendance' || path === '/admin/attendance') {
    preloadTemplates([path === '/attendance' ? 'modules/attendance/page.html' : 'modules/admin-attendance/page.html']);
  } else if (path === '/tasks') {
    preloadTemplates(['modules/tasks/page.html', 'components/task-card.html', 'components/status-tile.html']);
    prefetchApi('/api/tasks');
  } else if (path === '/tasks/create') {
    preloadTemplates(['modules/task-form/page.html']);
  } else if (path === '/admin/monitor') {
    preloadTemplates(['modules/admin-monitor/page.html', 'components/kpi-card.html', 'components/task-card.html']);
    prefetchApi('/api/admin/monitor');
  } else if (path === '/admin/export') {
    preloadTemplates(['modules/admin-export/page.html']);
  } else if (path === '/profile') {
    preloadTemplates(['modules/profile/page.html', 'components/profile-info-row.html', 'components/status-tile.html']);
    prefetchApi('/api/profile');
  }
}
