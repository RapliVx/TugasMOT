import { prefetchApi } from './api.js';
import { preloadTemplates } from './templates.js';

const SHARED_TEMPLATES = [
  'components/topbar.html',
  'components/bottom-nav.html',
  'components/alert-banner.html',
  'components/page-intro.html',
  'components/status-tile.html',
  'components/empty-state.html',
  'components/task-card.html',
  'components/delete-dialog.html',
  'components/profile-info-row.html',
  'pages/profile.html',
  'pages/error.html',
];

const USER_TEMPLATES = [
  'pages/tasks.html',
  'pages/task-form.html',
  'components/fab-create.html',
];

const ADMIN_TEMPLATES = [
  'pages/admin-monitor.html',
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

  preloadTemplates(['components/topbar.html', 'components/alert-banner.html', 'pages/login.html']);
}

export function prefetchRoute(href) {
  if (!href) return;
  const path = new URL(href, window.location.origin).pathname;

  if (path === '/tasks') {
    preloadTemplates(['pages/tasks.html', 'components/task-card.html', 'components/status-tile.html']);
    prefetchApi('/api/tasks');
  } else if (path === '/tasks/create') {
    preloadTemplates(['pages/task-form.html']);
  } else if (path === '/admin/monitor') {
    preloadTemplates(['pages/admin-monitor.html', 'components/kpi-card.html', 'components/task-card.html']);
    prefetchApi('/api/admin/monitor');
  } else if (path === '/profile') {
    preloadTemplates(['pages/profile.html', 'components/profile-info-row.html', 'components/status-tile.html']);
    prefetchApi('/api/profile');
  }
}
