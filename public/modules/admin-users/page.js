import { apiRequest } from '../../assets/js/core/api.js';
import { ref, renderTemplate, setMultilineText } from '../../assets/js/core/templates.js';
import { initExternalSubmitButtons, setFormLoading } from '../../assets/js/shared/dialogs.js';
import { bindDebouncedSearch, createFilterStore, populateSelectOptions } from '../../assets/js/shared/filters.js';
import { observeConnectedShapes } from '../../assets/js/shared/connected-shape.js';
import { renderPageIntro, renderShell } from '../../assets/js/shared/shell.js';
import { renderEmptyState } from '../../assets/js/shared/task-list.js';

function getFieldValue(el) {
  const inner = el?.shadowRoot?.querySelector('input, textarea');
  return String(inner?.value ?? el?.value ?? '');
}

function setFieldValue(el, value) {
  if (!el) return;
  el.value = value;
  const inner = el.shadowRoot?.querySelector('input, textarea');
  if (inner) inner.value = value;
}

export async function renderAdminUsersPage(panel, url) {
  await renderShell({ pageTitle: 'Kelola Pengguna', activeNav: 'users' });

  if (!panel.dataset.mounted) {
    panel.dataset.mounted = '1';
    const frag = await renderTemplate('modules/admin-users/page.html');
    panel.replaceChildren(frag);
    initExternalSubmitButtons(panel);

    await renderPageIntro(
      panel.querySelector('[data-ref="intro-slot"]'),
      'Kelola Pengguna',
      'Tambah, ubah, nonaktifkan, atau atur ulang kata sandi akun pembimbing dan siswa.'
    );

    const messageEl = panel.querySelector('[data-users-message]');
    const loadingBar = panel.querySelector('[data-ref="loading-bar"]');
    const searchInput = panel.querySelector('[data-users-search]');
    const roleSelect = panel.querySelector('[data-users-role]');
    const activeSelect = panel.querySelector('[data-users-active]');
    const listEl = panel.querySelector('[data-users-list]');
    const summaryEl = panel.querySelector('[data-ref="users-summary"]');
    const dialog = panel.querySelector('[data-user-dialog]');
    const form = panel.querySelector('[data-user-form]');
    const errorBox = panel.querySelector('[data-user-error]');
    const errorText = panel.querySelector('[data-user-error-text]');
    const passwordHint = panel.querySelector('[data-user-password-hint]');
    const submitBtn = panel.querySelector('[data-user-submit]');
    const deleteDialog = panel.querySelector('[data-user-delete-dialog]');
    const deleteName = panel.querySelector('[data-user-delete-name]');
    const deleteConfirm = panel.querySelector('[data-user-delete-confirm]');
    const assignmentWrap = panel.querySelector('[data-user-assignment]');
    const coordinatorWrap = panel.querySelector('[data-user-coordinator]');
    const teacherSelect = form.elements.teacher_id;
    const supervisorSelect = form.elements.supervisor_id;
    const coordinatorSelect = form.elements.is_coordinator;

    let state = { users: [], counts: {}, teachers: [], supervisors: [], editingId: null, deletingId: null, generation: 0, busy: false };
    const userStore = createFilterStore({
      basePath: '/admin/users',
      schema: {
        search: { default: '' },
        role: { default: '' },
        active: { default: '' },
      },
    });

    const setMessage = (text, variant = 'info') => {
      messageEl.textContent = text || '';
      messageEl.className = `alert-banner alert-banner--${variant}`;
      messageEl.hidden = !text;
    };

    const syncUrl = () => {
      userStore.syncUrl({
        search: searchInput.value.trim(),
        role: roleSelect.value,
        active: activeSelect.value,
      }, { push: false });
    };

    const renderSummary = () => {
      const counts = state.counts || {};
      const tiles = [
        { label: 'Total akun', value: counts.all ?? 0, modifier: 'info' },
        { label: 'Guru pembimbing', value: counts.teacher ?? 0, modifier: '' },
        { label: 'Pembimbing PKL', value: counts.supervisor ?? 0, modifier: '' },
        { label: 'Siswa', value: counts.student ?? 0, modifier: 'approved' },
        { label: 'Nonaktif', value: counts.inactive ?? 0, modifier: (counts.inactive ?? 0) > 0 ? 'attention' : '' },
      ];
      summaryEl.replaceChildren(...tiles.map((tile) => {
        const el = document.createElement('div');
        el.className = `status-tile${tile.modifier ? ` status-tile--${tile.modifier}` : ''}`;
        const value = document.createElement('span');
        value.className = 'status-tile__value';
        value.textContent = String(tile.value);
        const label = document.createElement('span');
        label.className = 'status-tile__label';
        label.textContent = tile.label;
        el.append(value, label);
        return el;
      }));
      observeConnectedShapes(summaryEl);
    };

    const renderUsers = async () => {
      listEl.replaceChildren();
      if (!state.users.length) {
        await renderEmptyState(listEl, {
          icon: 'group_off',
          title: 'Tidak ada akun yang sesuai filter',
          body: 'Ubah kata kunci pencarian, peran, atau status untuk melihat akun lainnya.',
        });
        return;
      }

      state.users.forEach((user) => {
        const card = document.createElement('m-card');
        card.setAttribute('variant', 'filled');
        card.setAttribute('full-width', '');
        card.setAttribute('actions-align', 'end');
        card.className = 'task-card user-card';
        card.setAttribute('headline', user.name);
        card.setAttribute('subhead', `@${user.username} | ${user.email}`);

        const avatar = document.createElement('span');
        avatar.className = 'avatar-initials';
        avatar.slot = 'avatar';
        avatar.setAttribute('aria-hidden', 'true');
        avatar.textContent = user.name.trim().split(/\s+/).slice(0, 2).map((part) => part[0]).join('').toUpperCase() || 'TM';
        card.appendChild(avatar);

        const pill = document.createElement('span');
        pill.className = `status-pill ${user.is_active ? 'status-pill--approved' : 'status-pill--revision'}`;
        pill.slot = 'header-action';
        const pillIcon = document.createElement('span');
        pillIcon.className = 'material-symbols-outlined';
        pillIcon.setAttribute('aria-hidden', 'true');
        pillIcon.textContent = user.is_active ? 'check_circle' : 'block';
        const pillText = document.createElement('span');
        pillText.textContent = user.is_active ? 'Aktif' : 'Nonaktif';
        pill.append(pillIcon, pillText);
        card.appendChild(pill);

        const body = document.createElement('div');
        body.className = 'task-card__body';
        const meta = document.createElement('p');
        meta.className = 'field-hint';
        meta.textContent = `${user.role_label}${user.is_coordinator ? ' (Koordinator)' : ''} | ${user.task_count} kegiatan | ${user.attendance_count} absensi`;
        const lastLogin = document.createElement('p');
        lastLogin.className = 'field-hint';
        lastLogin.textContent = `Terakhir masuk: ${user.last_login_label || '-'}`;
        body.append(meta, lastLogin);

        const actions = document.createElement('div');
        actions.className = 'card-action-group';
        actions.dataset.connected = 'row';
        actions.slot = 'actions';

        const editBtn = document.createElement('m-button');
        editBtn.setAttribute('type', 'button');
        editBtn.setAttribute('variant', 'tonal');
        editBtn.textContent = 'Ubah';
        editBtn.addEventListener('click', () => openEditor(user));
        actions.appendChild(editBtn);

        const toggleBtn = document.createElement('m-button');
        toggleBtn.setAttribute('type', 'button');
        toggleBtn.setAttribute('variant', 'tonal');
        toggleBtn.textContent = user.is_active ? 'Nonaktifkan' : 'Aktifkan';
        toggleBtn.addEventListener('click', () => toggleActive(user));
        actions.appendChild(toggleBtn);

        const delBtn = document.createElement('m-button');
        delBtn.setAttribute('type', 'button');
        delBtn.setAttribute('variant', 'tonal');
        delBtn.className = 'card-action-group__danger';
        delBtn.textContent = 'Hapus';
        delBtn.addEventListener('click', () => openDelete(user));
        actions.appendChild(delBtn);

        card.append(body, actions);
        listEl.appendChild(card);
      });
      observeConnectedShapes(listEl);
    };

    const load = async () => {
      const generation = ++state.generation;
      const params = new URLSearchParams();
      if (searchInput.value.trim()) params.set('search', searchInput.value.trim());
      if (roleSelect.value) params.set('role', roleSelect.value);
      if (activeSelect.value !== '') params.set('active', activeSelect.value);
      if (loadingBar) loadingBar.hidden = false;
      try {
        const data = await apiRequest(`/api/admin/users${params.size ? `?${params}` : ''}`, { noCache: true, skipDedup: true });
        if (generation !== state.generation || panel.hidden) return;
        state.users = data.users || [];
        state.counts = data.counts || {};
        state.teachers = data.teachers || [];
        state.supervisors = data.supervisors || [];
        renderSummary();
        await renderUsers();
      } catch (error) {
        if (generation === state.generation) setMessage(error.message || 'Gagal memuat daftar akun.', 'error');
      } finally {
        if (generation === state.generation && loadingBar) loadingBar.hidden = true;
      }
    };

    const showError = (text) => {
      errorText.textContent = text;
      errorBox.hidden = false;
    };
    const clearError = () => {
      errorBox.hidden = true;
      errorText.textContent = '';
    };

    const syncRoleFields = () => {
      const student = form.elements.role.value === 'student';
      assignmentWrap.hidden = !student;
      coordinatorWrap.hidden = student;
      if (student) coordinatorSelect.value = '0';
    };
    form.elements.role.addEventListener('change', syncRoleFields);
    const fillAssignments = (select, rows, selected) => {
      populateSelectOptions(select, rows, {
        emptyLabel: 'Belum ditugaskan',
        value: selected ? String(selected) : '',
        fallbackPrefix: 'Pembimbing',
      });
    };
    const openEditor = (user = null) => {
      state.editingId = user ? user.id : null;
      form.reset();
      clearError();
      setFormLoading(form, false);
      dialog.setAttribute('headline', user ? 'Ubah Akun' : 'Tambah Akun');
      passwordHint.hidden = !user;
      setFieldValue(form.querySelector('m-text-field[name="name"]'), user?.name || '');
      setFieldValue(form.querySelector('m-text-field[name="username"]'), user?.username || '');
      setFieldValue(form.querySelector('m-text-field[name="email"]'), user?.email || '');
      setFieldValue(form.querySelector('m-text-field[name="password"]'), '');
      form.elements.role.value = user?.role || 'student';
      form.elements.is_active.value = user ? (user.is_active ? '1' : '0') : '1';
      fillAssignments(teacherSelect, state.teachers, user?.teacher_id);
      fillAssignments(supervisorSelect, state.supervisors, user?.supervisor_id);
      coordinatorSelect.value = user?.is_coordinator ? '1' : '0';
      syncRoleFields();
      dialog.show();
    };

    const submitForm = async (event) => {
      event.preventDefault();
      if (state.busy) return;
      clearError();
      const body = {
        name: getFieldValue(form.querySelector('m-text-field[name="name"]')).trim(),
        username: getFieldValue(form.querySelector('m-text-field[name="username"]')).trim(),
        email: getFieldValue(form.querySelector('m-text-field[name="email"]')).trim(),
        role: form.elements.role.value,
        is_active: form.elements.is_active.value,
        teacher_id: teacherSelect.value,
        supervisor_id: supervisorSelect.value,
        is_coordinator: coordinatorSelect.value,
        password: getFieldValue(form.querySelector('m-text-field[name="password"]')),
      };
      if (!body.name || !body.username || !body.email) {
        showError('Nama, username, dan email wajib diisi.');
        return;
      }
      if (!state.editingId && !body.password) {
        showError('Kata sandi wajib diisi untuk akun baru.');
        return;
      }
      state.busy = true;
      submitBtn.disabled = true;
      setFormLoading(form, true);
      try {
        const endpoint = state.editingId ? `/api/admin/users/${state.editingId}` : '/api/admin/users';
        const res = await apiRequest(endpoint, { method: 'POST', body });
        dialog.close();
        setMessage(res.message || 'Akun berhasil disimpan.', 'success');
        await load();
      } catch (error) {
        if (error.data?.errors) {
          showError(Object.values(error.data.errors)[0] || error.message);
        } else {
          showError(error.message || 'Gagal menyimpan akun.');
        }
      } finally {
        state.busy = false;
        submitBtn.disabled = false;
        setFormLoading(form, false);
      }
    };

    const toggleActive = async (user) => {
      if (state.busy) return;
      state.busy = true;
      try {
        const res = await apiRequest(`/api/admin/users/${user.id}`, {
          method: 'POST',
          body: {
            name: user.name,
            username: user.username,
            email: user.email,
            role: user.role,
            is_active: user.is_active ? '0' : '1',
            password: '',
          },
        });
        setMessage(res.message || 'Status akun berhasil diubah.', 'success');
        await load();
      } catch (error) {
        setMessage(error.message || 'Gagal mengubah status akun.', 'error');
      } finally {
        state.busy = false;
      }
    };

    const openDelete = (user) => {
      state.deletingId = user.id;
      deleteName.textContent = `${user.name} (@${user.username})`;
      deleteDialog.show();
    };

    form.addEventListener('submit', submitForm);
    panel.querySelector('[data-user-close]').addEventListener('click', () => dialog.close());
    panel.querySelector('[data-users-add]').addEventListener('click', () => openEditor(null));
    const searchControl = bindDebouncedSearch(searchInput, () => {
      syncUrl();
      load();
    });
    panel.querySelector('[data-users-reset]').addEventListener('click', () => {
      searchControl.setValue('', { force: true });
      roleSelect.value = '';
      activeSelect.value = '';
      syncUrl();
      load();
    });
    const deleteCloseBtn = panel.querySelector('[data-user-delete-close]');
    deleteCloseBtn.addEventListener('click', () => deleteDialog.close());
    deleteConfirm.addEventListener('click', async () => {
      if (!state.deletingId || state.busy) return;
      state.busy = true;
      deleteConfirm.disabled = true;
      if (deleteCloseBtn) deleteCloseBtn.disabled = true;
      setFormLoading(deleteDialog, true);
      try {
        const res = await apiRequest(`/api/admin/users/${state.deletingId}/delete`, { method: 'POST' });
        deleteDialog.close();
        setMessage(res.message || 'Akun berhasil dihapus.', 'success');
        await load();
      } catch (error) {
        deleteDialog.close();
        setMessage(error.message || 'Gagal menghapus akun.', 'error');
      } finally {
        state.busy = false;
        deleteConfirm.disabled = false;
        if (deleteCloseBtn) deleteCloseBtn.disabled = false;
        setFormLoading(deleteDialog, false);
      }
    });

    roleSelect.addEventListener('change', () => { syncUrl(); load(); });
    activeSelect.addEventListener('change', () => { syncUrl(); load(); });

    panel._refreshUsers = () => load();
    panel._applyInitialFilters = (targetUrl) => {
      const values = userStore.readFromUrl(targetUrl);
      searchControl.setValue(values.search, { force: true });
      roleSelect.value = values.role;
      activeSelect.value = values.active;
    };
  }

  panel._applyInitialFilters(url);
  await panel._refreshUsers();
}
