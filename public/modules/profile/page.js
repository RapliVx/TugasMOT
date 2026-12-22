import { apiRequest, getCachedResponse } from '../../assets/js/core/api.js';
import { ref, renderTemplate } from '../../assets/js/core/templates.js';
import { renderPageIntro, renderShell } from '../../assets/js/shared/shell.js';

export async function renderProfilePage(panel) {
  await renderShell({ pageTitle: 'Profil', activeNav: 'profile' });

  if (!panel.dataset.mounted) {
    panel.dataset.mounted = '1';
    const frag = await renderTemplate('modules/profile/page.html');
    panel.replaceChildren(frag);

    await renderPageIntro(
      panel.querySelector('[data-ref="intro-slot"]'),
      'Profil Akun',
      'Identitas akun, ringkasan aktivitas, dan sesi login.'
    );

    panel._applyProfile = async (data) => {
      const user = data.user || {};
      const stats = data.stats || {};
      const isAdmin = user.role === 'admin';

      panel.querySelector('[data-ref="avatar"]').textContent = user.initials || 'TM';
      panel.querySelector('[data-ref="name"]').textContent = user.name || '';

      const badge = panel.querySelector('[data-ref="role-badge"]');
      badge.className = `profile-role-badge profile-role-badge--${isAdmin ? 'admin' : 'user'}`;
      panel.querySelector('[data-ref="role-icon"]').textContent = isAdmin ? 'admin_panel_settings' : 'badge';
      panel.querySelector('[data-ref="role-label"]').textContent = isAdmin ? 'Pengurus' : 'Anggota';

      const profileStack = panel.querySelector('[data-ref="profile-stack"]');
      profileStack.querySelectorAll('.profile-info-row').forEach((row) => row.remove());

      const rowsConfig = [
        ...(user.username ? [{ modifier: 'username', icon: 'alternate_email', label: 'Nama pengguna', value: user.username }] : []),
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

      panel.querySelector('[data-ref="activity-title"]').textContent = isAdmin ? 'Aktivitas verifikasi' : 'Aktivitas tugas';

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

      const stripEl = panel.querySelector('[data-ref="activity-strip"]');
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
  }

  const cached = getCachedResponse('/api/profile');
  if (cached) {
    if (panel._lastDataRef !== cached.data) {
      panel._lastDataRef = cached.data;
      await panel._applyProfile(cached.data);
    }
    if (cached.isFresh) return;
    apiRequest('/api/profile').then((fresh) => {
      panel._lastDataRef = fresh;
      return panel._applyProfile(fresh);
    }).catch(() => {});
    return;
  }

  const data = await apiRequest('/api/profile');
  panel._lastDataRef = data;
  await panel._applyProfile(data);
}
