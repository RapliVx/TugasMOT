import { isSupervisor } from '../../assets/js/core/access.js';
import { renderTemplate } from '../../assets/js/core/templates.js';
import { setFlash } from '../../assets/js/core/state.js';
import { flushFlashMessages, renderPageIntro, renderShell } from '../../assets/js/shared/shell.js';
import { initExternalSubmitButtons } from '../../assets/js/shared/dialogs.js';
import { setupAttendanceEditor } from '../../assets/js/shared/attendance-dialog.js';
import { observeConnectedShapes } from '../../assets/js/shared/connected-shape.js';
import { attendanceRequest, attendanceCard, bindHistory, bindAttendanceRefresh, canSignAttendance, node, pageControls } from '../../assets/js/shared/attendance.js';
import { openAttendanceSignature } from '../../assets/js/shared/attendance-signature.js';

export async function renderAdminAttendancePage(panel, url) {
  await renderShell({ pageTitle: 'Absensi Anggota', activeNav: 'attendance' });
  if (!panel._attendance) panel._attendance = mount(panel);
  const state = await panel._attendance;
  state.url = url;
  await state.load();
}

async function mount(panel) {
  panel.replaceChildren(await renderTemplate('modules/admin-attendance/page.html'));
  initExternalSubmitButtons(panel);
  await renderPageIntro(panel.querySelector('[data-ref="intro-slot"]'), 'Absensi Anggota', 'Konfirmasi kehadiran, periksa izin, dan koreksi catatan anggota.');
  const message = panel.querySelector('[data-attendance-message]');
  const dialog = panel.querySelector('[data-attendance-editor]');
  const filterDialog = panel.querySelector('[data-attendance-filter-dialog]');
  const filterForm = filterDialog.querySelector('[data-attendance-filter-form]');
  const memberSelect = filterDialog.querySelector('m-select[data-attendance-member-select]');
  const chipsEl = panel.querySelector('[data-attendance-filter-chips]');
  const filterBtn = panel.querySelector('[data-attendance-open-filter]');
  const exportLink = panel.querySelector('[data-attendance-export]');
  const activeWrap = panel.querySelector('[data-attendance-active-filters]');
  const searchInput = panel.querySelector('[data-attendance-search]');
  const add = panel.querySelector('[data-attendance-add]');
  const signSelected = panel.querySelector('[data-attendance-sign-selected]');
  const signToolbar = panel.querySelector('[data-attendance-sign-toolbar]');
  const selectedCount = panel.querySelector('[data-attendance-selected-count]');
  const clearSelection = panel.querySelector('[data-attendance-clear-selection]');
  const history = bindHistory(panel, true);
  const MAX_BATCH_SIGN = 50;
  const state = { url: new URL(window.location.href), generation: 0, data: null, sending: false, selected: new Map() };
  const syncSelection = () => {
    const count = state.selected.size;
    signToolbar.hidden = count === 0 || !isSupervisor();
    signSelected.hidden = count === 0 || !isSupervisor();
    signSelected.disabled = count === 0 || state.sending;
    selectedCount.textContent = count >= MAX_BATCH_SIGN
      ? `${count} absensi dipilih untuk diparaf (maksimal ${MAX_BATCH_SIGN}).`
      : `${count} absensi dipilih untuk diparaf.`;
    panel.querySelectorAll('[data-attendance-select]').forEach((box) => {
      const checked = state.selected.has(String(box.dataset.attendanceSelect));
      box.checked = checked;
      box.disabled = !checked && count >= MAX_BATCH_SIGN;
    });
  };
  const toggleSelection = (entry, checked) => {
    const id = String(entry.id);
    if (checked) {
      if (!state.selected.has(id) && state.selected.size >= MAX_BATCH_SIGN) {
        const box = panel.querySelector(`[data-attendance-select="${id}"]`);
        if (box) box.checked = false;
        message.textContent = `Maksimal ${MAX_BATCH_SIGN} absensi dapat diparaf dalam satu pilihan.`;
        message.setAttribute('role', 'alert');
        message.className = 'alert-banner alert-banner--error';
        syncSelection();
        return;
      }
      state.selected.set(id, { id: entry.id, version: entry.version, member_name: entry.member_name, attendance_date: entry.attendance_date });
    } else {
      state.selected.delete(id);
    }
    syncSelection();
  };
  const signEntry = (entry) => {
    openAttendanceSignature(entry, {
      onSaved: async (response) => {
        setFlash('success', response.message || 'Absensi ditandatangani.');
        await flushFlashMessages();
        state.selected.delete(String(entry.id));
        syncSelection();
        await state.load();
      },
    });
  };
  signSelected.addEventListener('click', () => {
    if (state.sending) return;
    const entries = [...state.selected.values()];
    if (!entries.length) return;
    openAttendanceSignature(entries, {
      onSaved: async (response) => {
        for (const item of response.signed || []) state.selected.delete(String(typeof item === 'object' ? item.id : item));
        syncSelection();
        const data = await state.load();
        if (!response.failed?.length) {
          setFlash('success', response.message || 'Absensi terpilih ditandatangani.');
          await flushFlashMessages();
        }
        return data?.roster || null;
      },
    });
  });
  clearSelection.addEventListener('click', () => { state.selected.clear(); syncSelection(); state.load(); });
  add.disabled = true;
  const edit = setupAttendanceEditor(panel, {
    getData: () => state.data ? { ...state.data, attendance_date: state.data.server_date } : null,
    onSaved: () => state.load(),
    onConflict: async (text) => {
      message.textContent = text;
      message.setAttribute('role', 'alert');
      message.className = 'alert-banner alert-banner--error';
      await state.load();
    },
    onSendingChange: (sending) => { state.sending = sending; },
  });
  const decide = async (entry, status) => {
    if (state.sending || dialog.hasAttribute('open')) return;
    if (entry.type !== 'present' || status !== 'approved') {
      edit(entry, status);
      return;
    }
    state.sending = true;
    try {
      const result = await attendanceRequest(`/api/admin/attendance/${entry.id}`, {
        method: 'POST',
        body: {
          attendance_date: entry.attendance_date,
          type: entry.type,
          status: 'approved',
          check_in_at: entry.check_in_at,
          version: entry.version,
          admin_note: 'Kehadiran dikonfirmasi melalui checklist oleh pengurus.',
        },
      });
      setFlash('success', result.message || 'Kehadiran berhasil dikonfirmasi.');
      await flushFlashMessages();
      await state.load();
    } catch (error) {
      message.textContent = error.message;
      message.setAttribute('role', 'alert');
      message.className = 'alert-banner alert-banner--error';
      if (error.status === 409) await state.load();
    } finally {
      state.sending = false;
    }
  };
  add.addEventListener('click', () => { if (!state.sending) edit(); });
  const filterParams = (filters) => {
    const params = new URLSearchParams();
    if (filters.status && filters.status !== 'all') params.set('status', filters.status);
    if (filters.user_id) params.set('user_id', String(filters.user_id));
    if (filters.type && filters.type !== 'all') params.set('type', filters.type);
    if (filters.date_from) params.set('date_from', filters.date_from);
    if (filters.date_to) params.set('date_to', filters.date_to);
    if (filters.search) params.set('search', filters.search);
    return params;
  };
  let searchTimer = null;
  const applySearch = (value, push = false) => {
    if (!state.data) return;
    const next = { ...(state.data.filters || {}), search: value.trim() };
    const qs = filterParams(next).toString();
    const target = `/admin/attendance${qs ? `?${qs}` : ''}`;
    if (target === currentPath()) return;
    if (push) window.history.pushState({}, '', target);
    else window.history.replaceState({}, '', target);
    state.url = new URL(target, window.location.origin);
    state.load();
  };
  searchInput.addEventListener('input', () => {
    window.clearTimeout(searchTimer);
    searchTimer = window.setTimeout(() => applySearch(searchInput.value), 300);
  });
  const currentPath = () => window.location.pathname + window.location.search;
  const applyFilters = (next, push = true) => {
    const qs = filterParams(next).toString();
    const target = `/admin/attendance${qs ? `?${qs}` : ''}`;
    if (target === currentPath()) {
      state.url = new URL(target, window.location.origin);
      state.load();
      return;
    }
    if (push) window.history.pushState({}, '', target);
    else window.history.replaceState({}, '', target);
    state.url = new URL(target, window.location.origin);
    state.load();
  };
  const renderMemberOptions = (members = []) => {
    const current = String(memberSelect.value || '');
    memberSelect.querySelectorAll('m-select-option:not([value=""])').forEach((option) => option.remove());
    members.forEach((member) => {
      const option = document.createElement('m-select-option');
      option.setAttribute('value', String(member.id));
      option.textContent = `${member.name}${Number(member.is_active) ? '' : ' (nonaktif)'}`;
      memberSelect.appendChild(option);
    });
    if (current && ![...memberSelect.querySelectorAll('m-select-option')].some((option) => option.value === current)) {
      const option = document.createElement('m-select-option');
      option.value = current;
      option.textContent = `Anggota #${current}`;
      memberSelect.appendChild(option);
    }
    memberSelect.value = current;
  };
  const readFilterDialog = () => ({
    status: state.data?.filters?.status || 'all',
    type: filterForm.elements.type.value,
    user_id: String(memberSelect.value || '').trim(),
    date_from: filterForm.elements.date_from.value.trim(),
    date_to: filterForm.elements.date_to.value.trim(),
  });
  const syncFilterDialog = (filters) => {
    filterForm.elements.type.value = filters.type || 'all';
    filterForm.elements.date_from.value = filters.date_from || '';
    filterForm.elements.date_to.value = filters.date_to || '';
    const member = filters.user_id ? String(filters.user_id) : '';
    if (member && ![...memberSelect.querySelectorAll('m-select-option')].some((option) => option.value === member)) {
      const option = document.createElement('m-select-option');
      option.value = member;
      option.textContent = filters.selectedMemberName || `Anggota #${member}`;
      memberSelect.appendChild(option);
    }
    memberSelect.value = member;
  };
  filterBtn.addEventListener('click', () => {
    if (!state.data) return;
    syncFilterDialog({ ...(state.data.filters || {}), selectedMemberName: state.data.selectedMemberName });
    filterDialog.show();
  });
  filterDialog.querySelectorAll('[data-close-dialog]').forEach((button) => button.addEventListener('click', () => filterDialog.close()));
  filterForm.addEventListener('submit', (event) => {
    event.preventDefault();
    filterDialog.close();
    applyFilters({ ...(state.data?.filters || {}), ...readFilterDialog(), search: state.data?.search || '' });
  });
  filterDialog.querySelector('[data-attendance-filter-reset]').addEventListener('click', () => {
    filterDialog.close();
    applyFilters({ status: state.data?.filters?.status || 'all', user_id: '', type: 'all', date_from: '', date_to: '', search: state.data?.search || '' });
  });
  chipsEl.addEventListener('change', (event) => {
    if (!state.data) return;
    const raw = event.detail?.value ?? chipsEl.value;
    const status = Array.isArray(raw) ? raw[0] : raw;
    applyFilters({ ...(state.data.filters || {}), status: status || 'all', search: state.data?.search || '' });
  });
  state.load = async () => {
    const request = ++state.generation;
    const target = new URL(state.url);
    panel.setAttribute('aria-busy', 'true');
    try {
      const data = await attendanceRequest(`/api/admin/attendance${target.search}`);
      if (request !== state.generation || panel.hidden || !panel.isConnected) return null;
      state.data = data;
      renderMemberOptions(data.members || []);
      const applied = data.filters || {};
      if (!filterDialog.hasAttribute('open')) syncFilterDialog({ ...applied, selectedMemberName: data.selectedMemberName });
      const exportQs = filterParams(applied).toString();
      exportLink.setAttribute('href', `/admin/attendance/export${exportQs ? `?${exportQs}` : ''}`);
      const statusValue = applied.status || 'all';
      chipsEl.value = statusValue;
      chipsEl.setAttribute('value', statusValue);
      chipsEl.querySelectorAll('m-chip').forEach((chip) => {
        const selected = chip.getAttribute('value') === statusValue;
        if ('selected' in chip) chip.selected = selected;
        chip.toggleAttribute('selected', selected);
      });
      const count = Number(data.advancedCount || 0);
      filterBtn.textContent = count > 0 ? `Filter Lanjutan (${count})` : 'Filter Lanjutan';
      if (data.search !== undefined && document.activeElement !== searchInput) {
        searchInput.value = data.search || '';
      }
      activeWrap.replaceChildren();
      if (count > 0) {
        activeWrap.hidden = false;
        if (data.selectedMemberName) {
          const pill = document.createElement('span');
          pill.className = 'active-filter-pill';
          pill.textContent = `Anggota: ${data.selectedMemberName}`;
          activeWrap.append(pill);
        }
        if (data.search) {
          const pill = document.createElement('span');
          pill.className = 'active-filter-pill';
          pill.textContent = `Cari: ${data.search}`;
          activeWrap.append(pill);
        }
        if (applied.type && applied.type !== 'all') {
          const pill = document.createElement('span');
          pill.className = 'active-filter-pill';
          pill.textContent = `Jenis: ${applied.type === 'present' ? 'Masuk' : 'Izin'}`;
          activeWrap.append(pill);
        }
        if (applied.date_from || applied.date_to) {
          const pill = document.createElement('span');
          pill.className = 'active-filter-pill';
          pill.textContent = `Tanggal: ${applied.date_from || 'Awal'} s/d ${applied.date_to || 'Akhir'}`;
          activeWrap.append(pill);
        }
      } else {
        activeWrap.hidden = true;
      }
      const list = panel.querySelector('[data-attendance-list]');
      const canManage = isSupervisor();
      add.hidden = !canManage;
      const signable = new Map(data.roster.filter((entry) => entry.id && canSignAttendance(entry)).map((entry) => [String(entry.id), entry]));
      [...state.selected.keys()].forEach((id) => {
        const fresh = signable.get(id);
        if (!fresh) {
          state.selected.delete(id);
          return;
        }
        state.selected.set(id, { id: fresh.id, version: fresh.version, member_name: fresh.member_name, attendance_date: fresh.attendance_date });
      });
      syncSelection();
      list.replaceChildren(...data.roster.map((entry) => attendanceCard({ ...entry, attendance_date: entry.attendance_date || data.attendance_date }, {
        history,
        ...(canManage ? {
          edit: (item) => { if (!state.sending) edit(item); },
          decision: decide,
          sign: { canSign: canSignAttendance, onSign: signEntry },
          select: { selected: state.selected, onChange: toggleSelection, max: MAX_BATCH_SIGN },
        } : {}),
      })));
      syncSelection();
      if (!data.roster.length) list.append(node('p', 'Tidak ada anggota yang sesuai filter.', 'empty-state'));
      observeConnectedShapes(list);
      add.disabled = !data.members.some((member) => Number(member.is_active));
      pageControls(panel, data, target);
      return data;
    } catch (error) {
      if (request === state.generation && !panel.hidden) message.textContent = error.message;
      return null;
    } finally {
      if (request === state.generation) panel.setAttribute('aria-busy', 'false');
    }
  };
  bindAttendanceRefresh(panel, () => { if (!state.sending && !dialog.hasAttribute('open') && !filterDialog.hasAttribute('open')) state.load(); });
  syncSelection();
  return state;
}
