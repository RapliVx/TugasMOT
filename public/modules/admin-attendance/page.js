import { mountPagination } from '../../assets/js/components/ui.js';
import { isSupervisor } from '../../assets/js/core/access.js';
import { renderTemplate } from '../../assets/js/core/templates.js';
import { setFlash } from '../../assets/js/core/state.js';
import { flushFlashMessages, renderPageIntro, renderShell } from '../../assets/js/shared/shell.js';
import { initExternalSubmitButtons } from '../../assets/js/shared/dialogs.js';
import { setupAttendanceEditor } from '../../assets/js/shared/attendance-dialog.js';
import { bindDebouncedSearch, bindFilterChips, createFilterStore, syncFilterChips } from '../../assets/js/shared/filters.js';
import { observeConnectedShapes } from '../../assets/js/shared/connected-shape.js';
import { renderEmptyState } from '../../assets/js/shared/task-list.js';
import { attendanceRequest, attendanceCard, bindHistory, bindAttendanceRefresh, canSignAttendance, displayDate, pageControls } from '../../assets/js/shared/attendance.js';
import { openAttendanceSignature } from '../../assets/js/shared/attendance-signature.js';

export async function renderAdminAttendancePage(panel, url) {
  const canManage = isSupervisor();
  await renderShell({
    pageTitle: canManage ? 'Kelola Absensi & Paraf' : 'Pantau Absensi Siswa',
    activeNav: 'attendance',
  });
  if (!panel._attendance) panel._attendance = mount(panel);
  const state = await panel._attendance;
  state.url = url;
  await state.load();
}

async function mount(panel) {
  const supervisor = isSupervisor();
  const [pageFrag, historyFrag] = await Promise.all([
    renderTemplate('modules/admin-attendance/page.html'),
    renderTemplate('components/history-dialog.html'),
  ]);
  panel.replaceChildren(pageFrag, historyFrag);
  await mountPagination(panel.querySelector('[data-ref="pagination-slot"]'), { ariaLabel: 'Halaman absensi siswa' });
  initExternalSubmitButtons(panel);
  await renderPageIntro(
    panel.querySelector('[data-ref="intro-slot"]'),
    supervisor ? 'Kelola Absensi & Paraf' : 'Pantau Absensi Siswa',
    supervisor
      ? 'Konfirmasi kehadiran, periksa izin, koreksi catatan, dan bubuhkan tanda tangan siswa PKL.'
      : 'Pantau kehadiran dan pengajuan izin siswa bimbingan Anda (hanya baca).'
  );
  const message = panel.querySelector('[data-attendance-message]');
  const dialog = panel.querySelector('[data-attendance-editor]');
  const chipsEl = panel.querySelector('[data-attendance-filter-chips]');
  const exportLink = panel.querySelector('[data-attendance-export]');
  const searchInput = panel.querySelector('[data-attendance-search]');
  const dateFrom = panel.querySelector('[data-attendance-date-from]');
  const dateTo = panel.querySelector('[data-attendance-date-to]');
  const add = panel.querySelector('[data-attendance-add]');
  const importLink = panel.querySelector('[data-attendance-import]');
  const signSelected = panel.querySelector('[data-attendance-sign-selected]');
  const bulkBar = panel.querySelector('[data-attendance-bulk-bar]');
  const bulkCount = panel.querySelector('[data-attendance-bulk-count]');
  const clearSelection = panel.querySelector('[data-attendance-clear-selection]');
  const pendingLeaveHint = panel.querySelector('[data-attendance-pending-leave]');
  const quickGroupsWrap = panel.querySelector('[data-attendance-quick-groups]');
  const quickGroupMode = panel.querySelector('[data-attendance-quick-group-mode]');
  const quickGroupList = panel.querySelector('[data-attendance-quick-group-list]');
  const signToolbar = panel.querySelector('[data-attendance-sign-toolbar]');
  const selectedCount = panel.querySelector('[data-attendance-selected-count]');
  const selectAll = panel.querySelector('[data-attendance-select-all]');
  const history = bindHistory(panel, true);
  const MAX_BATCH_SIGN = 50;
  const state = { url: new URL(window.location.href), generation: 0, data: null, sending: false, signable: [], selected: new Set(), groupMode: 'date' };
  const selectedEntries = () => state.signable.filter((entry) => state.selected.has(String(entry.id)));
  const renderQuickGroups = () => {
    if (!quickGroupsWrap || !quickGroupList) return;
    const showGroups = isSupervisor() && state.signable.length > 1;
    quickGroupsWrap.hidden = !showGroups;
    if (!showGroups) {
      quickGroupList.replaceChildren();
      return;
    }
    const groups = new Map();
    for (const entry of state.signable) {
      const key = state.groupMode === 'member' ? `u:${entry.user_id}` : `d:${entry.attendance_date}`;
      const label = state.groupMode === 'member' ? (entry.member_name || `Siswa #${entry.user_id}`) : displayDate(entry.attendance_date);
      if (!groups.has(key)) groups.set(key, { key, label, items: [] });
      groups.get(key).items.push(entry);
    }
    quickGroupList.replaceChildren(...[...groups.values()].map((group) => {
      const allSelected = group.items.every((item) => state.selected.has(String(item.id)));
      const btn = document.createElement('m-button');
      btn.setAttribute('type', 'button');
      btn.setAttribute('variant', allSelected ? 'tonal' : 'outlined');
      btn.className = 'attendance-quick-group-btn';
      btn.dataset.groupKey = group.key;
      btn.disabled = state.sending;
      btn.textContent = `${group.label} (${group.items.length})`;
      btn.addEventListener('click', () => {
        if (state.sending) return;
        const targetChecked = !group.items.every((item) => state.selected.has(String(item.id)));
        for (const item of group.items) {
          const id = String(item.id);
          if (targetChecked) state.selected.add(id);
          else state.selected.delete(id);
          const box = panel.querySelector(`[data-attendance-select="${id}"]`);
          if (box) box.checked = targetChecked;
          const card = panel.querySelector(`[data-attendance-card-id="${id}"]`);
          if (card) card.classList.toggle('attendance-card--selected', targetChecked);
        }
        syncSelection();
      });
      return btn;
    }));
  };
  const syncSelection = () => {
    const signable = state.signable.length;
    const selected = selectedEntries();
    const count = selected.length;
    const visible = signable > 0 && isSupervisor();
    signToolbar.hidden = !visible;
    bulkBar.hidden = !(count > 0 && isSupervisor());
    bulkCount.textContent = `${count} absensi dipilih`;
    clearSelection.disabled = state.sending;
    signSelected.hidden = !(count > 0 && isSupervisor());
    signSelected.disabled = !(count > 0) || state.sending;
    signSelected.textContent = count > 1 ? `Paraf semua (${count})` : 'Paraf';
    selectAll.checked = signable > 0 && count === signable;
    selectAll.indeterminate = count > 0 && count < signable;
    selectAll.disabled = !visible || state.sending;
    selectedCount.textContent = signable > MAX_BATCH_SIGN
      ? `${signable} absensi dapat diparaf. Satu batch dibatasi ${MAX_BATCH_SIGN} catatan; persempit filter terlebih dahulu.`
      : `${count} dipilih dari ${signable} absensi siap diparaf.`;
    renderQuickGroups();
  };
  const setSelected = (id, checked) => {
    const key = String(id);
    if (checked) state.selected.add(key);
    else state.selected.delete(key);
    const card = panel.querySelector(`[data-attendance-card-id="${key}"]`);
    if (card) card.classList.toggle('attendance-card--selected', checked);
    syncSelection();
  };
  const toggleAll = (checked) => {
    state.selected = new Set(checked ? state.signable.map((entry) => String(entry.id)) : []);
    panel.querySelectorAll('[data-attendance-select]').forEach((box) => { box.checked = checked; });
    panel.querySelectorAll('[data-attendance-card-id]').forEach((card) => { card.classList.toggle('attendance-card--selected', checked); });
    syncSelection();
  };
  const signEntry = (entry) => {
    openAttendanceSignature(entry, {
      onSaved: async (response) => {
        setFlash('success', response.message || 'Absensi ditandatangani.');
        await flushFlashMessages();
        await state.load();
      },
    });
  };
  const signAll = () => {
    if (state.sending) return;
    const chosen = selectedEntries();
    const entries = chosen.slice(0, MAX_BATCH_SIGN).map((entry) => ({
      id: entry.id, version: entry.version, member_name: entry.member_name, attendance_date: entry.attendance_date, type: entry.type,
    }));
    if (!entries.length) return;
    if (chosen.length > MAX_BATCH_SIGN) {
      message.textContent = `Maksimal ${MAX_BATCH_SIGN} absensi diparaf sekaligus. Persempit filter untuk memilih sisanya.`;
      message.setAttribute('role', 'alert');
      message.className = 'alert-banner alert-banner--error';
    }
    openAttendanceSignature(entries, {
      onSaved: async (response) => {
        const signed = new Set((response.signed || []).map((item) => String(typeof item === 'object' ? item.id : item)));
        for (const id of signed) state.selected.delete(id);
        const data = await state.load();
        if (!response.failed?.length) {
          setFlash('success', response.message || 'Absensi ditandatangani.');
          await flushFlashMessages();
        }
        return data?.roster || null;
      },
      onClosedAfterPartial: async (response) => {
        setFlash(response.signed?.length ? 'success' : 'error', response.message || 'Sebagian absensi dilewati.');
        await flushFlashMessages();
      },
    });
  };
  signSelected.addEventListener('click', signAll);
  clearSelection.addEventListener('click', () => toggleAll(false));
  selectAll.addEventListener('change', (event) => toggleAll(Boolean(event.detail?.checked ?? selectAll.checked)));
  bindFilterChips(quickGroupMode, (mode) => {
    state.groupMode = mode === 'member' ? 'member' : 'date';
    renderQuickGroups();
  });
  add.disabled = true;
  const edit = setupAttendanceEditor(panel, {
    getData: () => state.data ? { ...state.data, attendance_date: state.data.server_date } : null,
    onSaved: () => state.load(),
    onConflict: async (text) => {
      message.textContent = text;
      message.setAttribute('role', 'alert');
      message.className = 'alert-banner alert-banner--error';
      await state.load({ preserveMessage: true });
    },
    onSendingChange: (sending) => { state.sending = sending; },
  });
  const decide = (entry, status) => {
    if (state.sending || dialog.hasAttribute('open')) return;
    edit(entry, status);
  };
  add.addEventListener('click', () => { if (!state.sending) edit(); });
  const attendanceStore = createFilterStore({
    basePath: '/admin/attendance',
    schema: {
      status: { default: '' },
      user_id: { default: '' },
      type: { default: '' },
      date_from: { default: '' },
      date_to: { default: '' },
      search: { default: '' },
    },
  });
  const filterParams = (filters) => attendanceStore.toParams(filters);
  const currentPath = () => window.location.pathname + window.location.search;
  const searchControl = bindDebouncedSearch(searchInput, (value) => {
    if (!state.data) return;
    const next = { ...(state.data.filters || {}), search: value };
    const target = attendanceStore.buildUrl(next);
    if (target === currentPath()) return;
    window.history.replaceState({}, '', target);
    state.url = new URL(target, window.location.origin);
    state.load();
  });
  const applyFilters = (next, push = true) => {
    const target = attendanceStore.buildUrl(next);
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
  const applyDateFilters = () => {
    if (!state.data) return;
    applyFilters({
      ...(state.data.filters || {}),
      date_from: dateFrom.value.trim(),
      date_to: dateTo.value.trim(),
      search: searchInput.value.trim(),
    });
  };
  dateFrom.addEventListener('change', applyDateFilters);
  dateTo.addEventListener('change', applyDateFilters);
  bindFilterChips(chipsEl, (status) => {
    if (!state.data) return;
    const nextStatus = status || 'all';
    const baseFilters = { ...(state.data.filters || {}), status: nextStatus, search: searchInput.value.trim() };
    const hadExplicitRange = state.url.searchParams.has('date_from') || state.url.searchParams.has('date_to');
    if (nextStatus === 'signable' && !hadExplicitRange) {
      baseFilters.date_from = '';
      baseFilters.date_to = '';
    }
    applyFilters(baseFilters);
  });
  state.load = async ({ preserveMessage = false } = {}) => {
    const request = ++state.generation;
    const target = new URL(state.url);
    panel.setAttribute('aria-busy', 'true');
    try {
      const data = await attendanceRequest(`/api/admin/attendance${target.search}`);
      if (request !== state.generation || panel.hidden || !panel.isConnected) return null;
      state.data = data;
      const applied = data.filters || {};
      if (document.activeElement !== dateFrom) dateFrom.value = applied.date_from || '';
      if (document.activeElement !== dateTo) dateTo.value = applied.date_to || '';
      if (data.server_date) {
        dateFrom.max = data.server_date;
        dateTo.max = data.server_date;
      }
      searchControl.setValue(data.search || '');
      const exportFilters = applied.status === 'signable' ? { ...applied, status: 'all' } : applied;
      const exportQs = filterParams(exportFilters).toString();
      exportLink.setAttribute('href', `/admin/attendance/export${exportQs ? `?${exportQs}` : ''}`);
      syncFilterChips(chipsEl, applied.status || 'all');
      const list = panel.querySelector('[data-attendance-list]');
      const canManage = isSupervisor();
      const pendingLeaves = Number(data.pending_leave_count || 0);
      if (pendingLeaveHint) {
        pendingLeaveHint.hidden = !(canManage && pendingLeaves > 0);
        pendingLeaveHint.textContent = pendingLeaves > 0
          ? `Ada ${pendingLeaves} pengajuan izin menunggu keputusan sebelum dapat diparaf.`
          : '';
      }
      add.hidden = !canManage;
      if (importLink) importLink.hidden = !canManage;
      state.signable = data.roster.filter((entry) => entry.id && canSignAttendance(entry));
      const signableIds = new Set(state.signable.map((entry) => String(entry.id)));
      state.selected = new Set([...state.selected].filter((id) => signableIds.has(id)));
      syncSelection();
      list.replaceChildren(...data.roster.map((entry) => attendanceCard({ ...entry, attendance_date: entry.attendance_date || data.attendance_date }, {
        history,
        ...(canManage ? {
          edit: (item) => { if (!state.sending) edit(item); },
          decision: decide,
          sign: { canSign: canSignAttendance, onSign: signEntry },
          ...(canSignAttendance(entry) ? {
            select: {
              checked: state.selected.has(String(entry.id)),
              disabled: state.sending,
              onChange: (checked) => setSelected(entry.id, checked),
            },
          } : {}),
        } : {}),
      })));
      syncSelection();
      if (!data.roster.length) {
        await renderEmptyState(list, {
          icon: 'event_busy',
          title: 'Tidak ada siswa yang sesuai filter',
          body: 'Ubah status, rentang tanggal, atau kata kunci pencarian untuk melihat catatan absensi lainnya.',
        });
      }
      observeConnectedShapes(list);
      add.disabled = !data.members.some((member) => Number(member.is_active));
      pageControls(panel, data, target);
      if (!preserveMessage) {
        message.className = 'alert-banner alert-banner--info';
        message.setAttribute('role', 'status');
        message.textContent = applied.status === 'signable'
          ? `${data.total} absensi siap diparaf.`
          : `Menampilkan ${data.roster.length} dari ${data.total} catatan absensi.`;
      }
      return data;
    } catch (error) {
      if (request === state.generation && !panel.hidden) {
        message.className = 'alert-banner alert-banner--error';
        message.setAttribute('role', 'alert');
        message.textContent = error.message;
      }
      return null;
    } finally {
      if (request === state.generation) panel.setAttribute('aria-busy', 'false');
    }
  };
  bindAttendanceRefresh(panel, () => {
    if (!state.sending && !dialog.hasAttribute('open') && !document.querySelector('m-dialog[data-attendance-signature][open]')) {
      state.load();
    }
  });
  syncSelection();
  return state;
}
