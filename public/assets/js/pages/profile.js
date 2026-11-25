import { apiRequest, getCachedResponse } from '../core/api.js';
import { ref, renderTemplate } from '../core/templates.js';
import { renderPageIntro, renderShell } from '../modules/shell.js';

export async function renderProfilePage() {
  const pageSlot = document.getElementById('page-slot');

  const [, frag] = await Promise.all([
    renderShell({ pageTitle: 'Profil', activeNav: 'profile' }),
    renderTemplate('pages/profile.html'),
  ]);

  pageSlot.replaceChildren(frag);
  const pageRoot = pageSlot.querySelector('.page-stack');

  await renderPageIntro(
    pageSlot.querySelector('[data-ref="intro-slot"]'),
    'Profil Akun',
    'Identitas akun, ringkasan aktivitas, dan sesi login.'
  );

  const applyData = async (data) => {
    const user = data.user || {};
    const stats = data.stats || {};
    const isAdmin = user.role === 'admin';

    pageSlot.querySelector('[data-ref="avatar"]').textContent = user.initials || 'TM';
    pageSlot.querySelector('[data-ref="name"]').textContent = user.name || '';

    const badge = pageSlot.querySelector('[data-ref="role-badge"]');
    badge.className = `profile-role-badge profile-role-badge--${isAdmin ? 'admin' : 'user'}`;
    pageSlot.querySelector('[data-ref="role-icon"]').textContent = isAdmin ? 'admin_panel_settings' : 'badge';
    pageSlot.querySelector('[data-ref="role-label"]').textContent = isAdmin ? 'Pengurus' : 'Anggota';

    const profileStack = pageSlot.querySelector('[data-ref="profile-stack"]');
    profileStack.querySelectorAll('.profile-info-row').forEach((row) => row.remove());

    const rowsConfig = [
      { modifier: 'email', icon: 'mail', label: 'Email', value: user.email || '-' },
      { modifier: 'login', icon: 'login', label: 'Terakhir masuk', value: user.last_login_at_label || '-' },
      { modifier: 'joined', icon: 'calendar_month', label: 'Bergabung', value: user.created_at_label || '-' },
    ];

    const rowFrags = await Promise.all(rowsConfig.map((row) => renderTemplate('components/profile-info-row.html', (f) => {
      ref(f, 'row').classList.add(`profile-info-row--${row.modifier}`);
      ref(f, 'icon').textContent = row.icon;
      ref(f, 'label').textContent = row.label;
      ref(f, 'value').textContent = row.value;
    })));
    profileStack.append(...rowFrags);

    pageSlot.querySelector('[data-ref="activity-title"]').textContent = isAdmin ? 'Aktivitas verifikasi' : 'Aktivitas tugas';

    const tilesConfig = isAdmin
      ? [
          { href: '/admin/monitor', icon: 'assignment', value: stats.total_tasks ?? 0, label: 'Total tugas', modifier: 'info' },
          { href: '/admin/monitor?status=pending', icon: 'schedule', value: stats.pending_queue ?? 0, label: 'Antrean pending', modifier: (stats.pending_queue ?? 0) > 0 ? 'attention' : 'pending' },
          { href: '/admin/monitor', icon: 'fact_check', value: stats.verified_by_me ?? 0, label: 'Diverifikasi Anda', modifier: 'approved' },
        ]
      : [
          { href: '/tasks?status=pending', icon: 'schedule', value: stats.pending ?? 0, label: 'Pending', modifier: 'pending' },
          { href: '/tasks?status=approved', icon: 'check_circle', value: stats.approved ?? 0, label: 'Disetujui', modifier: 'approved' },
          { href: '/tasks?status=revision', icon: 'edit_note', value: stats.revision ?? 0, label: 'Perlu revisi', modifier: (stats.revision ?? 0) > 0 ? 'attention' : '' },
        ];

    const stripEl = pageSlot.querySelector('[data-ref="activity-strip"]');
    const tileFrags = await Promise.all(tilesConfig.map((tile) => renderTemplate('components/status-tile.html', (f) => {
      const el = ref(f, 'tile');
      el.setAttribute('href', tile.href);
      if (tile.modifier) el.classList.add(`status-tile--${tile.modifier}`);
      const iconEl = ref(f, 'icon');
      iconEl.textContent = tile.icon;
      iconEl.hidden = false;
      ref(f, 'value').textContent = String(tile.value);
      ref(f, 'label').textContent = tile.label;
    })));
    stripEl.replaceChildren(...tileFrags);
  };

  const cached = getCachedResponse('/api/profile');
  if (cached) {
    await applyData(cached.data);
    if (cached.isFresh) return;
    apiRequest('/api/profile').then((fresh) => {
      if (pageSlot.contains(pageRoot)) {
        applyData(fresh);
      }
    }).catch(() => {});
    return;
  }

  const data = await apiRequest('/api/profile');
  if (pageSlot.contains(pageRoot)) {
    await applyData(data);
  }
}
