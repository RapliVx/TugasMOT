import { isStaff, isStudent } from './access.js';
import { prefetchApi } from './api.js';
import { ensureChartJs } from '../shared/charts.js';
import { preloadTemplates } from './templates.js';

const SHARED_TEMPLATES = [
  'components/topbar.html',
  'components/app-nav.html',
  'components/alert-banner.html',
  'components/page-intro.html',
  'components/status-tile.html',
  'components/stat-tile.html',
  'components/status-pill.html',
  'components/pagination.html',
  'components/file-dropzone.html',
  'components/today-shortcut.html',
  'components/user-card.html',
  'components/announcement-card.html',
  'components/audit-card.html',
  'components/recap-member-card.html',
  'components/history-dialog.html',
  'components/empty-state.html',
  'components/task-card.html',
  'components/delete-dialog.html',
  'components/profile-info-row.html',
  'modules/journal/page.html',
  'modules/profile/page.html',
  'modules/error/page.html',
];

const USER_TEMPLATES = [
  'modules/attendance/page.html',
  'modules/tasks/page.html',
  'modules/task-form/page.html',
  'modules/announcements/page.html',
  'modules/admin-audit/page.html',
  'components/fab-create.html',
  'components/filter-dialog.html',
];

const ADMIN_TEMPLATES = [
  'modules/admin-export/page.html',
  'modules/admin-attendance/page.html',
  'modules/visits/page.html',
  'modules/visit-form/page.html',
  'modules/admin-monitor/page.html',
  'modules/admin-dashboard/page.html',
  'modules/admin-users/page.html',
  'modules/admin-recap/page.html',
  'modules/admin-audit/page.html',
  'modules/admin-settings/page.html',
  'modules/announcements/page.html',
  'components/kpi-card.html',
  'components/filter-dialog.html',
  'components/verify-dialog.html',
];

export function preloadForRole(role) {
  if (isStaff(role)) {
    preloadTemplates([...SHARED_TEMPLATES, ...ADMIN_TEMPLATES]);
    prefetchApi('/api/admin/monitor');
    prefetchApi('/api/profile');
    prefetchApi('/api/notifications');
    return;
  }

  if (isStudent(role)) {
    preloadTemplates([...SHARED_TEMPLATES, ...USER_TEMPLATES]);
    prefetchApi('/api/tasks');
    prefetchApi('/api/profile');
    prefetchApi('/api/notifications');
    return;
  }

  preloadTemplates(['components/topbar.html', 'components/alert-banner.html', 'modules/login/page.html']);
}

export function prefetchRoute(href) {
  if (!href) return;
  const path = new URL(href, window.location.origin).pathname;

  if (path === '/journal' || path === '/daily-journal') {
    preloadTemplates(['modules/journal/page.html']);
  } else if (path === '/attendance' || path === '/admin/attendance') {
    preloadTemplates([path === '/attendance' ? 'modules/attendance/page.html' : 'modules/admin-attendance/page.html', 'components/filter-dialog.html']);
  } else if (path === '/visits' || path === '/visits/create') {
    preloadTemplates(['modules/visits/page.html', 'modules/visit-form/page.html']);
  } else if (path === '/tasks') {
    preloadTemplates(['modules/tasks/page.html', 'components/task-card.html', 'components/status-tile.html']);
    prefetchApi('/api/tasks');
  } else if (path === '/tasks/create') {
    preloadTemplates(['modules/task-form/page.html']);
  } else if (path === '/admin/dashboard') {
    preloadTemplates(['modules/admin-dashboard/page.html', 'components/kpi-card.html', 'components/status-tile.html']);
    prefetchApi('/api/admin/dashboard');
    ensureChartJs();
  } else if (path === '/admin/monitor') {
    preloadTemplates(['modules/admin-monitor/page.html', 'components/kpi-card.html', 'components/task-card.html']);
    prefetchApi('/api/admin/monitor');
  } else if (path === '/admin/export') {
    preloadTemplates(['modules/admin-export/page.html']);
  } else if (path === '/admin/users') {
    preloadTemplates(['modules/admin-users/page.html']);
    prefetchApi('/api/admin/users');
  } else if (path === '/admin/recap') {
    preloadTemplates(['modules/admin-recap/page.html']);
  } else if (path === '/admin/audit' || path === '/audit') {
    preloadTemplates(['modules/admin-audit/page.html']);
    prefetchApi(path === '/audit' ? '/api/audit' : '/api/admin/audit');
  } else if (path === '/admin/settings') {
    preloadTemplates(['modules/admin-settings/page.html']);
  } else if (path === '/announcements') {
    preloadTemplates(['modules/announcements/page.html']);
    prefetchApi('/api/announcements');
  } else if (path === '/profile') {
    preloadTemplates(['modules/profile/page.html', 'components/profile-info-row.html', 'components/status-tile.html']);
    prefetchApi('/api/profile');
  }
}
