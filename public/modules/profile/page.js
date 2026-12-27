import { canonicalRole, roleIcon, roleLabel } from '../../assets/js/core/access.js';
import { apiRequest, getCachedResponse } from '../../assets/js/core/api.js';
import { canInstall, promptInstall } from '../../assets/js/core/pwa.js';
import { setFlash } from '../../assets/js/core/state.js';
import { ref, renderTemplate } from '../../assets/js/core/templates.js';
import { initExternalSubmitButtons, setFormLoading } from '../../assets/js/shared/dialogs.js';
import { flushFlashMessages, renderPageIntro, renderShell } from '../../assets/js/shared/shell.js';

function getFieldValue(el) {
  const inner = el?.shadowRoot?.querySelector('input');
  return String(inner?.value ?? el?.value ?? '');
}

function setFieldValue(el, value) {
  if (!el) return;
  el.value = value;
  const inner = el.shadowRoot?.querySelector('input');
  if (inner) inner.value = value;
}

export async function renderProfilePage(panel) {
  await renderShell({ pageTitle: 'Profil', activeNav: 'profile' });

  if (!panel.dataset.mounted) {
    panel.dataset.mounted = '1';
    const frag = await renderTemplate('modules/profile/page.html');
    panel.replaceChildren(frag);
    initExternalSubmitButtons(panel);

    await renderPageIntro(
      panel.querySelector('[data-ref="intro-slot"]'),
      'Profil Akun',
      'Identitas akun, ringkasan aktivitas, dan sesi login.'
    );

    const passwordDialog = panel.querySelector('#password-dialog');
    const passwordForm = panel.querySelector('#password-form');
    const passwordError = panel.querySelector('[data-password-error]');
    const passwordErrorText = panel.querySelector('[data-password-error-text]');
    const openPasswordBtn = panel.querySelector('#open-password-dialog');
    const installRow = panel.querySelector('[data-ref="install-row"]');
    const installBtn = panel.querySelector('[data-ref="install-btn"]');
    let saving = false;

    const clearPasswordError = () => {
      passwordError.hidden = true;
      passwordErrorText.textContent = '';
      ['current_password', 'new_password', 'confirm_password'].forEach((name) => {
        passwordForm.querySelector(`m-text-field[name="${name}"]`)?.removeAttribute('error');
      });
    };

    const showPasswordError = (text, fieldName = null) => {
      passwordErrorText.textContent = text;
      passwordError.hidden = false;
      if (fieldName) passwordForm.querySelector(`m-text-field[name="${fieldName}"]`)?.setAttribute('error', '');
    };

    openPasswordBtn?.addEventListener('click', () => {
      passwordForm.reset();
      ['current_password', 'new_password', 'confirm_password'].forEach((name) => {
        setFieldValue(passwordForm.querySelector(`m-text-field[name="${name}"]`), '');
      });
      clearPasswordError();
      setFormLoading(passwordForm, false);
      passwordDialog.show();
    });

    passwordDialog.querySelectorAll('[data-close-dialog]').forEach((btn) => {
      btn.addEventListener('click', () => passwordDialog.close?.());
    });

    passwordForm.addEventListener('submit', async (event) => {
      event.preventDefault();
      if (saving) return;
      clearPasswordError();
      const current = getFieldValue(passwordForm.querySelector('m-text-field[name="current_password"]'));
      const next = getFieldValue(passwordForm.querySelector('m-text-field[name="new_password"]'));
      const confirm = getFieldValue(passwordForm.querySelector('m-text-field[name="confirm_password"]'));
      if (!current) return showPasswordError('Kata sandi saat ini wajib diisi.', 'current_password');
      if (!next || next.length < 8) return showPasswordError('Kata sandi baru minimal 8 karakter.', 'new_password');
      if (next !== confirm) return showPasswordError('Konfirmasi kata sandi tidak cocok.', 'confirm_password');

      saving = true;
      setFormLoading(passwordForm, true);
      try {
        const res = await apiRequest('/api/profile/password', {
          method: 'POST',
          body: { current_password: current, new_password: next, confirm_password: confirm },
        });
        passwordDialog.close();
        setFlash('success', res.message || 'Kata sandi berhasil diperbarui.');
        await flushFlashMessages();
      } catch (error) {
        const field = error.data?.errors ? Object.keys(error.data.errors)[0] : null;
        const text = error.data?.errors ? Object.values(error.data.errors)[0] : (error.message || 'Gagal memperbarui kata sandi.');
        showPasswordError(text, field);
      } finally {
        saving = false;
        setFormLoading(passwordForm, false);
      }
    });

    const syncInstallRow = () => {
      if (installRow) installRow.hidden = !canInstall();
    };
    document.addEventListener('tugasmot:install-available', syncInstallRow);
    syncInstallRow();
    installBtn?.addEventListener('click', async () => {
      await promptInstall();
      syncInstallRow();
    });

    panel._applyProfile = async (data) => {
      const user = data.user || {};
      const stats = data.stats || {};
      const role = canonicalRole(user.role) || 'student';

      panel.querySelector('[data-ref="avatar"]').textContent = user.initials || 'TM';
      panel.querySelector('[data-ref="name"]').textContent = user.name || '';

      const badge = panel.querySelector('[data-ref="role-badge"]');
      badge.className = `profile-role-badge profile-role-badge--${role}`;
      panel.querySelector('[data-ref="role-icon"]').textContent = roleIcon(role);
      panel.querySelector('[data-ref="role-label"]').textContent = `${roleLabel(role)}${user.is_coordinator ? ' · Koordinator' : ''}`;

      const profileStack = panel.querySelector('[data-ref="profile-stack"]');
      profileStack.querySelectorAll('.profile-info-row').forEach((row) => row.remove());

      const rowsConfig = [
        ...(user.username ? [{ modifier: 'username', icon: 'alternate_email', label: 'Nama pengguna', value: user.username }] : []),
        { modifier: 'email', icon: 'mail', label: 'Email', value: user.email || '-' },
        ...(role === 'student' ? [
          { modifier: 'teacher', icon: 'co_present', label: 'Guru pembimbing', value: user.teacher_name || 'Belum ditugaskan' },
          { modifier: 'supervisor', icon: 'supervisor_account', label: 'Pembimbing PKL', value: user.supervisor_name || 'Belum ditugaskan' },
        ] : []),
        { modifier: 'login', icon: 'login', label: 'Terakhir masuk', value: user.last_login_at_label || '-' },
        { modifier: 'joined', icon: 'calendar_month', label: 'Bergabung', value: user.created_at_label || '-' },
      ];

      panel.querySelectorAll('[data-student-only]').forEach((el) => {
        el.hidden = role !== 'student';
      });

      const rowFrags = await Promise.all(rowsConfig.map((row) => renderTemplate('components/profile-info-row.html', (f) => {
        ref(f, 'row').classList.add(`profile-info-row--${row.modifier}`);
        ref(f, 'icon').textContent = row.icon;
        ref(f, 'label').textContent = row.label;
        ref(f, 'value').textContent = row.value;
      })));
      profileStack.append(...rowFrags);

      const activityTitle = role === 'teacher'
        ? 'Ringkasan siswa bimbingan'
        : role === 'supervisor'
          ? 'Aktivitas pembimbing PKL'
          : 'Aktivitas jurnal siswa';
      panel.querySelector('[data-ref="activity-title"]').textContent = activityTitle;

      const tilesConfig = role === 'teacher'
        ? [
            { href: '/journal', icon: 'school', value: stats.assigned_students ?? 0, label: 'Siswa bimbingan', modifier: 'info' },
            { href: '/admin/monitor', icon: 'assignment', value: stats.total_tasks ?? 0, label: 'Total kegiatan', modifier: '' },
            { href: '/journal', icon: 'comment', value: stats.comments_by_me ?? 0, label: 'Catatan ditulis', modifier: 'approved' },
          ]
        : role === 'supervisor'
          ? [
              { href: '/admin/monitor', icon: 'assignment', value: stats.total_tasks ?? 0, label: 'Total kegiatan', modifier: 'info' },
              { href: '/admin/monitor?status=pending', icon: 'schedule', value: stats.pending_queue ?? 0, label: 'Antrean verifikasi', modifier: (stats.pending_queue ?? 0) > 0 ? 'attention' : 'pending' },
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

  const loadingBar = panel.querySelector('[data-ref="loading-bar"]');
  if (loadingBar) loadingBar.hidden = false;
  try {
    const data = await apiRequest('/api/profile');
    panel._lastDataRef = data;
    await panel._applyProfile(data);
  } finally {
    if (loadingBar) loadingBar.hidden = true;
  }
}
