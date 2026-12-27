import { apiRequest, invalidateApiCache, refreshSession } from '../core/api.js';
import { prefetchRoute } from '../core/preload.js';
import { appState, consumeFlash, navigate, setFlash } from '../core/state.js';
import {
  canonicalRole,
  homeForRole,
  isCoordinator,
  isStaff,
  isSupervisor,
  isTeacher,
  roleIcon,
  roleLabel,
  roleWorkspaceLabel,
} from '../core/access.js';
import { ref, renderTemplate } from '../core/templates.js';
import { initNotifications } from './notifications.js';
import { syncThemeControls } from './theme.js';

let mountedShellKey = null;

function buildRoleNavigation(role, exportQuery = '') {
  const qs = exportQuery ? `?${exportQuery}` : '';
  const normalized = canonicalRole(role);
  const coordinator = isCoordinator();

  if (normalized === 'teacher') {
    const groups = [
      {
        label: 'Pemantauan Bimbingan',
        items: [
          { value: 'dashboard', href: '/admin/dashboard', icon: 'dashboard', label: 'Dashboard Guru', mobileLabel: 'Beranda', spa: true },
          { value: 'journal', href: '/journal', icon: 'menu_book', label: 'Catatan Harian', mobileLabel: 'Jurnal', spa: true },
          { value: 'monitor', href: '/admin/monitor', icon: 'visibility', label: 'Pantau Kegiatan', mobileLabel: 'Kegiatan', spa: true },
          { value: 'attendance', href: '/admin/attendance', icon: 'event_available', label: 'Pantau Absensi', mobileLabel: 'Absensi', spa: true },
        ],
      },
      {
        label: 'Rekap & Informasi',
        items: [
          { value: 'recap', href: '/admin/recap', icon: 'calendar_view_month', label: 'Rekap Bulanan', spa: true },
          { value: 'export', href: `/admin/export${qs}`, icon: 'download', label: 'Ekspor Laporan', spa: true },
          { value: 'announcements', href: '/announcements', icon: 'campaign', label: 'Pengumuman', spa: true },
          { value: 'audit', href: '/admin/audit', icon: 'history', label: 'Riwayat Audit', spa: true },
        ],
      },
    ];
    if (coordinator) {
      groups.push({
        label: 'Koordinator',
        items: [
          { value: 'users', href: '/admin/users', icon: 'group', label: 'Kelola Pengguna', spa: true },
          { value: 'settings', href: '/admin/settings', icon: 'settings', label: 'Pengaturan', spa: true },
        ],
      });
    }
    groups.push({
      label: 'Akun',
      items: [{ value: 'profile', href: '/profile', icon: 'person', label: 'Profil', mobileLabel: 'Profil', spa: true }],
    });
    return {
      groups,
      mobileValues: ['dashboard', 'journal', 'monitor', 'attendance', 'profile'],
    };
  }

  if (normalized === 'supervisor') {
    const groups = [
      {
        label: 'Pembimbingan Lapangan',
        items: [
          { value: 'dashboard', href: '/admin/dashboard', icon: 'dashboard', label: 'Dashboard PKL', mobileLabel: 'Beranda', spa: true },
          { value: 'journal', href: '/journal', icon: 'menu_book', label: 'Catatan & Paraf', mobileLabel: 'Jurnal', spa: true },
          { value: 'monitor', href: '/admin/monitor', icon: 'fact_check', label: 'Verifikasi Kegiatan', mobileLabel: 'Tugas', spa: true },
          { value: 'attendance', href: '/admin/attendance', icon: 'event_available', label: 'Kelola Absensi', mobileLabel: 'Absensi', spa: true },
        ],
      },
      {
        label: 'Laporan & Informasi',
        items: [
          { value: 'recap', href: '/admin/recap', icon: 'calendar_view_month', label: 'Rekap Bulanan', spa: true },
          { value: 'export', href: `/admin/export${qs}`, icon: 'download', label: 'Ekspor & Impor', spa: true },
          { value: 'announcements', href: '/announcements', icon: 'campaign', label: 'Pengumuman', spa: true },
          { value: 'audit', href: '/admin/audit', icon: 'history', label: 'Riwayat Audit', spa: true },
        ],
      },
    ];
    if (coordinator) {
      groups.push({
        label: 'Koordinator',
        items: [
          { value: 'users', href: '/admin/users', icon: 'group', label: 'Kelola Pengguna', spa: true },
          { value: 'settings', href: '/admin/settings', icon: 'settings', label: 'Pengaturan', spa: true },
        ],
      });
    }
    groups.push({
      label: 'Akun',
      items: [{ value: 'profile', href: '/profile', icon: 'person', label: 'Profil', mobileLabel: 'Profil', spa: true }],
    });
    return {
      groups,
      mobileValues: ['dashboard', 'journal', 'monitor', 'attendance', 'profile'],
    };
  }

  return {
    groups: [
      {
        label: 'Harian PKL',
        items: [
          { value: 'journal', href: '/journal', icon: 'menu_book', label: 'Catatan Harian', mobileLabel: 'Jurnal', spa: true },
          { value: 'tasks', href: '/tasks', icon: 'task_alt', label: 'Jurnal Kegiatan', mobileLabel: 'Kegiatan', spa: true },
          { value: 'create', href: '/tasks/create', icon: 'add_circle', label: 'Catat Kegiatan', spa: true },
          { value: 'attendance', href: '/attendance', icon: 'event_available', label: 'Absensi Saya', mobileLabel: 'Absensi', spa: true },
        ],
      },
      {
        label: 'Informasi & Akun',
        items: [
          { value: 'announcements', href: '/announcements', icon: 'campaign', label: 'Pengumuman', mobileLabel: 'Info', spa: true },
          { value: 'audit', href: '/audit', icon: 'history', label: 'Riwayat Audit', mobileLabel: 'Audit', spa: true },
          { value: 'profile', href: '/profile', icon: 'person', label: 'Profil', mobileLabel: 'Profil', spa: true },
        ],
      },
    ],
    mobileValues: ['journal', 'tasks', 'attendance', 'announcements', 'profile'],
  };
}

export async function renderAlertBanner({ variant = 'info', icon = 'info', message = '', htmlNode = null }) {
  return renderTemplate('components/alert-banner.html', (frag) => {
    const banner = ref(frag, 'banner');
    const iconEl = ref(frag, 'icon');
    const contentEl = ref(frag, 'content');
    const msgEl = ref(frag, 'message');

    banner.className = `alert-banner alert-banner--${variant}`;
    banner.setAttribute('role', variant === 'error' ? 'alert' : 'status');
    iconEl.textContent = icon;

    if (htmlNode) {
      contentEl.innerHTML = '';
      contentEl.appendChild(htmlNode);
    } else {
      msgEl.textContent = message;
    }
  });
}

export async function renderPageIntro(slot, title, subtitle) {
  const frag = await renderTemplate('components/page-intro.html', (f) => {
    ref(f, 'title').textContent = title;
    const subEl = ref(f, 'subtitle');
    if (subtitle) {
      subEl.textContent = subtitle;
      subEl.hidden = false;
    }
  });
  slot.replaceChildren(frag);
}

export async function renderShell({ pageTitle = '', activeNav = '', hasFab = false, exportQuery = '' }) {
  document.title = pageTitle ? `${pageTitle} | TugasMOT` : 'TugasMOT';

  const shellEl = document.querySelector('.app-shell');
  const topbarSlot = document.getElementById('app-topbar-slot');
  const mainEl = document.getElementById('main-content');
  const navSlot = document.getElementById('app-nav-slot');
  const flashSlot = document.getElementById('flash-slot');

  const isAuth = Boolean(appState.authenticated && appState.user);
  const role = isAuth ? canonicalRole(appState.user.role) : 'guest';
  const homePath = isAuth ? homeForRole(role) : '/login';
  const shellKey = `${appState.user?.id || ''}:${role}:${isCoordinator()}`;

  if (shellEl) {
    shellEl.className = `app-shell ${isAuth ? 'app-shell--auth' : 'app-shell--guest'}`;
    shellEl.setAttribute('data-role', role);
  }
  mainEl.className = `app-main ${isAuth ? (hasFab ? 'app-main--has-fab' : '') : 'app-main--guest'}`.trim();

  if (mountedShellKey !== shellKey) {
    mountedShellKey = shellKey;

    const topbarFrag = await renderTemplate('components/topbar.html', (f) => {
      const homeLink = ref(f, 'home-link');
      const titleEl = ref(f, 'page-title');
      const rolePill = ref(f, 'role-pill');
      const logoutBtn = f.getElementById('topbar-logout-btn');
      const notificationHost = ref(f, 'notification-host');

      homeLink.setAttribute('href', homePath);
      if (isAuth && pageTitle) {
        titleEl.textContent = pageTitle;
        titleEl.hidden = false;
      }
      if (rolePill) {
        if (isAuth) {
          rolePill.textContent = isCoordinator() ? `${roleLabel(role)} · Koordinator` : roleLabel(role);
          rolePill.hidden = false;
        } else {
          rolePill.textContent = '';
          rolePill.hidden = true;
        }
      }
      logoutBtn.hidden = !isAuth;
      if (notificationHost) notificationHost.hidden = !isAuth;
    });
    topbarSlot.replaceChildren(topbarFrag);
    syncThemeControls(topbarSlot);
    if (isAuth) {
      initNotifications(topbarSlot.querySelector('[data-ref="notification-host"]'));
    }

    if (isAuth) {
      const { groups, mobileValues } = buildRoleNavigation(role, exportQuery);
      const flatItems = groups.flatMap((group) => group.items);
      const navFrag = await renderTemplate('components/app-nav.html', (f) => {
        const bar = ref(f, 'nav-bar');
        bar.setAttribute('value', activeNav);
        const mobileNavItems = mobileValues
          .map((value) => flatItems.find((item) => item.value === value))
          .filter(Boolean);

        mobileNavItems.forEach((item) => {
          const el = document.createElement('m-navigation-bar-item');
          el.setAttribute('value', item.value);
          // Omit href on SPA items so m-navigation-bar renders a button instead of a native <a> link.
          if (!item.spa) {
            el.setAttribute('href', item.href);
          } else {
            el.setAttribute('data-nav-href', item.href);
          }
          el.setAttribute('icon', `<span class="material-symbols-outlined" aria-hidden="true">${item.icon}</span>`);
          el.setAttribute('selected-icon', `<span class="material-symbols-outlined" aria-hidden="true">${item.icon}</span>`);
          el.textContent = item.mobileLabel || item.label;
          bar.appendChild(el);
        });

        bar.addEventListener('change', (event) => {
          const selected = event.detail?.value ?? bar.value;
          const item = [...bar.querySelectorAll('[data-nav-href]')].find((el) => el.getAttribute('value') === selected);
          const href = item?.getAttribute('data-nav-href');
          if (href) navigate(href);
        });

        const nameParts = String(appState.user?.name || '').trim().split(/\s+/).filter(Boolean);
        const initials = nameParts.length === 0
          ? 'TM'
          : nameParts.length === 1
            ? nameParts[0].slice(0, 2).toUpperCase()
            : `${nameParts[0][0]}${nameParts[nameParts.length - 1][0]}`.toUpperCase();

        ref(f, 'side-avatar').textContent = initials;
        ref(f, 'side-workspace').textContent = roleWorkspaceLabel(role);
        ref(f, 'side-name').textContent = appState.user?.name || '';
        ref(f, 'side-role-icon').textContent = roleIcon(role);
        ref(f, 'side-role').textContent = `${roleLabel(role)}${isCoordinator() ? ' · Koordinator' : ''}`;

        const sideList = ref(f, 'side-list');
        const createSideNavContent = (iconName, labelText) => {
          const iconEl = document.createElement('span');
          iconEl.className = 'material-symbols-outlined';
          iconEl.setAttribute('aria-hidden', 'true');
          iconEl.textContent = iconName;
          const labelEl = document.createElement('span');
          labelEl.textContent = labelText;
          return [iconEl, labelEl];
        };

        groups.forEach((group) => {
          const section = document.createElement('div');
          section.className = 'side-nav-group';
          section.setAttribute('role', 'group');
          section.setAttribute('aria-label', group.label);

          const labelEl = document.createElement('span');
          labelEl.className = 'side-nav-group__label';
          labelEl.textContent = group.label;
          section.appendChild(labelEl);

          group.items.forEach((item) => {
            const isCurrent = item.value === activeNav;
            if (item.spa) {
              const btn = document.createElement('button');
              btn.type = 'button';
              btn.className = `side-nav-item${isCurrent ? ' is-active' : ''}`;
              btn.setAttribute('data-nav-value', item.value);
              btn.setAttribute('data-nav-href', item.href);
              if (isCurrent) btn.setAttribute('aria-current', 'page');
              btn.append(...createSideNavContent(item.icon, item.label));
              section.appendChild(btn);
            } else {
              const link = document.createElement('a');
              link.className = 'side-nav-item';
              link.setAttribute('data-nav-value', item.value);
              link.setAttribute('href', item.href);
              link.append(...createSideNavContent(item.icon, item.label));
              section.appendChild(link);
            }
          });

          sideList.appendChild(section);
        });
      });
      navSlot.replaceChildren(navFrag);
    } else {
      navSlot.replaceChildren();
    }
  } else {
    const titleEl = topbarSlot.querySelector('[data-ref="page-title"]');
    if (titleEl) {
      titleEl.textContent = isAuth && pageTitle ? pageTitle : '';
      titleEl.hidden = !(isAuth && pageTitle);
    }

    const navBar = navSlot.querySelector('[data-ref="nav-bar"]');
    if (navBar) {
      navBar.setAttribute('value', activeNav);
      if ('value' in navBar) {
        navBar.value = activeNav;
      }
    }

    navSlot.querySelectorAll('.side-nav-item[data-nav-value]').forEach((el) => {
      const isCurrent = el.getAttribute('data-nav-value') === activeNav;
      el.classList.toggle('is-active', isCurrent);
      if (isCurrent) {
        el.setAttribute('aria-current', 'page');
      } else {
        el.removeAttribute('aria-current');
      }
    });

    if (isStaff(role)) {
      const exportQs = exportQuery ? `?${exportQuery}` : '';
      const exportItem = navSlot.querySelector('m-navigation-bar-item[value="export"]');
      if (exportItem) {
        exportItem.setAttribute('data-nav-href', `/admin/export${exportQs}`);
      }
      const sideExport = navSlot.querySelector('.side-nav-item[data-nav-value="export"]');
      if (sideExport) {
        sideExport.setAttribute('data-nav-href', `/admin/export${exportQs}`);
      }
    }
  }

  await flushFlashMessages(flashSlot);
}

export async function flushFlashMessages(flashSlot = document.getElementById('flash-slot')) {
  if (!flashSlot) return;
  const flash = consumeFlash();
  flashSlot.replaceChildren();
  if (!flash || !flash.message) return;

  const isSuccess = flash.type === 'success';
  const banner = await renderAlertBanner({
    variant: isSuccess ? 'success' : 'error',
    icon: isSuccess ? 'check_circle' : 'error',
    message: flash.message,
  });
  flashSlot.appendChild(banner);

  if (isSuccess) {
    const snackbar = document.createElement('m-snackbar');
    snackbar.setAttribute('message', flash.message);
    snackbar.setAttribute('duration', 'short');
    snackbar.setAttribute('dismissible', '');
    snackbar.setAttribute('close-label', 'Tutup notifikasi');
    flashSlot.appendChild(snackbar);
    if (typeof snackbar.show === 'function') {
      snackbar.show();
    }
  }
}

export function initShellActions() {
  document.addEventListener('click', async (event) => {
    if (!(event.target instanceof Element)) return;
    const logoutBtn = event.target.closest('[data-action="logout"]');
    if (!logoutBtn) return;

    event.preventDefault();
    logoutBtn.disabled = true;
    try {
      const res = await apiRequest('/api/auth/logout', { method: 'POST' });
      appState.authenticated = false;
      appState.user = null;
      appState.sessionLoaded = true;
      mountedShellKey = null;
      invalidateApiCache();
      document.getElementById('page-slot')?.replaceChildren();
      await refreshSession().catch(() => null);
      await navigate(res.redirect || '/login?keluar=1', { replace: true });
    } catch (err) {
      setFlash('error', err.message || 'Gagal keluar dari akun.');
      await flushFlashMessages();
    } finally {
      logoutBtn.disabled = false;
    }
  });

  document.addEventListener('click', (event) => {
    if (!(event.target instanceof Element)) return;
    const navTarget = event.target.closest('[data-nav-href]');
    if (!navTarget || navTarget.tagName.toLowerCase() === 'm-navigation-bar-item') return;
    event.preventDefault();
    const href = navTarget.getAttribute('data-nav-href');
    if (href) {
      navigate(href);
    }
  });

  const handlePrefetch = (event) => {
    if (!(event.target instanceof Element)) return;
    const target = event.target.closest('[data-nav-href]');
    if (!target) return;
    prefetchRoute(target.getAttribute('data-nav-href'));
  };
  document.addEventListener('pointerenter', handlePrefetch, true);
  document.addEventListener('focusin', handlePrefetch);
}

export { isTeacher, isSupervisor };
