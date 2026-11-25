import { apiRequest } from '../core/api.js';
import { appState, consumeFlash, navigate, setFlash } from '../core/state.js';
import { ref, renderTemplate } from '../core/templates.js';
import { syncThemeControls } from './theme.js';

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

  const topbarSlot = document.getElementById('app-topbar-slot');
  const mainEl = document.getElementById('main-content');
  const bottomNavSlot = document.getElementById('app-bottom-nav-slot');
  const flashSlot = document.getElementById('flash-slot');

  const isAuth = appState.authenticated && appState.user;
  const role = appState.user?.role || '';
  const homePath = isAuth ? (role === 'admin' ? '/admin/monitor' : '/tasks') : '/login';

  mainEl.className = `app-main ${isAuth ? (hasFab ? 'app-main--has-fab' : '') : 'app-main--guest'}`.trim();

  const topbarFrag = await renderTemplate('components/topbar.html', (f) => {
    const homeLink = ref(f, 'home-link');
    const titleEl = ref(f, 'page-title');
    const logoutBtn = f.getElementById('topbar-logout-btn');

    homeLink.setAttribute('href', homePath);
    if (isAuth && pageTitle) {
      titleEl.textContent = pageTitle;
      titleEl.hidden = false;
    }
    logoutBtn.hidden = !isAuth;
  });
  topbarSlot.replaceChildren(topbarFrag);
  syncThemeControls(topbarSlot);

  if (isAuth) {
    const qs = exportQuery ? `?${exportQuery}` : '';
    const navItems = role === 'admin'
      ? [
          { value: 'monitor', href: '/admin/monitor', icon: 'fact_check', label: 'Monitoring', spa: true },
          { value: 'export', href: `/admin/monitor/export${qs}`, icon: 'download', label: 'Export', spa: false },
          { value: 'profile', href: '/profile', icon: 'person', label: 'Profil', spa: true },
        ]
      : [
          { value: 'tasks', href: '/tasks', icon: 'task_alt', label: 'Tugas Saya', spa: true },
          { value: 'create', href: '/tasks/create', icon: 'add_circle', label: 'Setor Tugas', spa: true },
          { value: 'profile', href: '/profile', icon: 'person', label: 'Profil', spa: true },
        ];

    const navFrag = await renderTemplate('components/bottom-nav.html', (f) => {
      const bar = ref(f, 'nav-bar');
      bar.setAttribute('value', activeNav);
      navItems.forEach((item) => {
        const el = document.createElement('m-navigation-bar-item');
        el.setAttribute('value', item.value);
        el.setAttribute('href', item.href);
        if (item.spa) {
          el.setAttribute('data-nav-href', item.href);
        }
        el.setAttribute('icon', `<span class="material-symbols-outlined" aria-hidden="true">${item.icon}</span>`);
        if (item.value !== 'export') {
          el.setAttribute('selected-icon', `<span class="material-symbols-outlined" aria-hidden="true">${item.icon}</span>`);
        }
        el.textContent = item.label;
        bar.appendChild(el);
      });
    });
    bottomNavSlot.replaceChildren(navFrag);
  } else {
    bottomNavSlot.replaceChildren();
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
    const logoutBtn = event.target.closest('[data-action="logout"]');
    if (!logoutBtn) return;

    event.preventDefault();
    logoutBtn.disabled = true;
    try {
      const res = await apiRequest('/api/auth/logout', { method: 'POST' });
      appState.authenticated = false;
      appState.user = null;
      await navigate(res.redirect || '/login?keluar=1', { replace: true });
    } catch (err) {
      setFlash('error', err.message || 'Gagal keluar dari akun.');
      await flushFlashMessages();
    } finally {
      logoutBtn.disabled = false;
    }
  });

  document.addEventListener('click', (event) => {
    const navTarget = event.target.closest('[data-nav-href]');
    if (!navTarget) return;
    event.preventDefault();
    const href = navTarget.getAttribute('data-nav-href');
    if (href) {
      navigate(href);
    }
  });
}
