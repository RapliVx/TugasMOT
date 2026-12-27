import { isSupervisor } from '../../assets/js/core/access.js';
import { renderTemplate } from '../../assets/js/core/templates.js';
import { setFlash } from '../../assets/js/core/state.js';
import { flushFlashMessages, renderPageIntro, renderShell } from '../../assets/js/shared/shell.js';
import { initExternalSubmitButtons } from '../../assets/js/shared/dialogs.js';
import { setupAttendanceEditor } from '../../assets/js/shared/attendance-dialog.js';
import { observeConnectedShapes } from '../../assets/js/shared/connected-shape.js';
import { renderEmptyState } from '../../assets/js/shared/task-list.js';
import { attendanceRequest, attendanceCard, bindHistory, bindAttendanceRefresh, canSignAttendance, pageControls } from '../../assets/js/shared/attendance.js';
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
  panel.replaceChildren(await renderTemplate('modules/admin-attendance/page.html'));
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
  const signToolbar = panel.querySelector('[data-attendance-sign-toolbar]');
  const selectedCount = panel.querySelector('[data-attendance-selected-count]');
  const selectAll = panel.querySelector('[data-attendance-select-all]');
  const history = bindHistory(panel, true);
  const MAX_BATCH_SIGN = 50;
  const state = { url: new URL(window.location.href), generation: 0, data: null, sending: false, signable: [], selected: new Set() };
  const selectedEntries = () => state.signable.filter((entry) => state.selected.has(String(entry.id)));
  const syncSelection = () => {
    const signable = state.signable.length;
    const selected = selectedEntries();
    const count = selected.length;
    const visible = signable > 0 && isSupervisor();
    signToolbar.hidden = !visible;
    signSelected.hidden = !(count > 0 && isSupervisor());
    signSelected.disabled = !(count > 0) || state.sending;
    signSelected.textContent = count > 1 ? `Paraf semua (${count})` : 'Paraf';
    selectAll.checked = signable > 0 && count === signable;
    selectAll.indeterminate = count > 0 && count < signable;
    selectAll.disabled = !visible || state.sending;
    selectedCount.textContent = signable > MAX_BATCH_SIGN
      ? `${signable} absensi dapat diparaf. Satu batch dibatasi ${MAX_BATCH_SIGN} catatan; persempit filter terlebih dahulu.`
      : `${count} dipilih dari ${signable} absensi siap diparaf.`;
  };
  const setSelected = (id, checked) => {
    const key = String(id);
    if (checked) state.selected.add(key);
    else state.selected.delete(key);
    syncSelection();
  };
  const toggleAll = (checked) => {
    state.selected = new Set(checked ? state.signable.map((entry) => String(entry.id)) : []);
    panel.querySelectorAll('[data-attendance-select]').forEach((box) => { box.checked = checked; });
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
      id: entry.id, version: entry.version, member_name: entry.member_name, attendance_date: entry.attendance_date,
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
    });
  };
  signSelected.addEventListener('click', signAll);
  selectAll.addEventListener('change', (event) => toggleAll(Boolean(event.detail?.checked ?? selectAll.checked)));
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
  const decide = (entry, status) => {
    if (state.sending || dialog.hasAttribute('open')) return;
    edit(entry, status);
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
  const applyDateFilters = () => {
    if (!state.data) return;
    applyFilters({
      ...(state.data.filters || {}),
      date_from: dateFrom.value.trim(),
      date_to: dateTo.value.trim(),
      search: state.data?.search || '',
    });
  };
  dateFrom.addEventListener('change', applyDateFilters);
  dateTo.addEventListener('change', applyDateFilters);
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
      const applied = data.filters || {};
      if (document.activeElement !== dateFrom) dateFrom.value = applied.date_from || '';
      if (document.activeElement !== dateTo) dateTo.value = applied.date_to || '';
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
      const list = panel.querySelector('[data-attendance-list]');
      const canManage = isSupervisor();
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
      return data;
    } catch (error) {
      if (request === state.generation && !panel.hidden) message.textContent = error.message;
      return null;
    } finally {
      if (request === state.generation) panel.setAttribute('aria-busy', 'false');
    }
  };
  bindAttendanceRefresh(panel, () => { if (!state.sending && !dialog.hasAttribute('open')) state.load(); });
  syncSelection();
  return state;
}
