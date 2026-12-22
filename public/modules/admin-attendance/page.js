import { renderTemplate } from '../../assets/js/core/templates.js';
import { navigate, setFlash } from '../../assets/js/core/state.js';
import { flushFlashMessages, renderPageIntro, renderShell } from '../../assets/js/shared/shell.js';
import { initExternalSubmitButtons } from '../../assets/js/shared/dialogs.js';
import { setupAttendanceEditor } from '../../assets/js/shared/attendance-dialog.js';
import { observeConnectedShapes } from '../../assets/js/shared/connected-shape.js';
import { attendanceRequest, attendanceCard, bindHistory, bindAttendanceRefresh, node, pageControls } from '../../assets/js/shared/attendance.js';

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
  observeConnectedShapes(panel.querySelector('.attendance-filter-fields'));
  await renderPageIntro(panel.querySelector('[data-ref="intro-slot"]'), 'Absensi Anggota', 'Konfirmasi kehadiran, periksa izin, dan koreksi catatan anggota.');
  const filters = panel.querySelector('[data-attendance-filters]');
  const message = panel.querySelector('[data-attendance-message]');
  const dialog = panel.querySelector('[data-attendance-editor]');
  const add = panel.querySelector('[data-attendance-add]');
  const history = bindHistory(panel, true);
  const state = { url: new URL(window.location.href), generation: 0, data: null, sending: false };
  add.disabled = true;
  const options = (select, members, blank = false) => {
    select.replaceChildren();
    if (blank) {
      const option = node('option', 'Semua anggota');
      option.value = '';
      select.append(option);
    }
    for (const member of members) {
      const option = node('option', `${member.name}${Number(member.is_active) ? '' : ' (nonaktif)'}`);
      option.value = member.id;
      select.append(option);
    }
  };
  const edit = setupAttendanceEditor(panel, {
    getData: () => state.data,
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
  filters.addEventListener('submit', (event) => {
    event.preventDefault();
    navigate(`/admin/attendance?${new URLSearchParams(new FormData(filters))}`);
  });
  state.load = async () => {
    const request = ++state.generation;
    const target = new URL(state.url);
    panel.setAttribute('aria-busy', 'true');
    try {
      const data = await attendanceRequest(`/api/admin/attendance${target.search}`);
      if (request !== state.generation || panel.hidden || !panel.isConnected) return;
      state.data = data;
      options(filters.elements.user_id, data.members, true);
      filters.elements.attendance_date.value = data.attendance_date;
      for (const key of ['user_id', 'status', 'type']) filters.elements[key].value = target.searchParams.get(key) || (key === 'user_id' ? '' : 'all');
      const list = panel.querySelector('[data-attendance-list]');
      list.replaceChildren(...data.roster.map((entry) => attendanceCard({ ...entry, attendance_date: entry.attendance_date || data.attendance_date }, { history, edit: (entry) => { if (!state.sending) edit(entry); }, decision: decide })));
      if (!data.roster.length) list.append(node('p', 'Tidak ada anggota yang sesuai filter.', 'empty-state'));
      observeConnectedShapes(list);
      add.disabled = !data.members.some((member) => Number(member.is_active));
      pageControls(panel, data, target);
    } catch (error) {
      if (request === state.generation && !panel.hidden) message.textContent = error.message;
    } finally {
      if (request === state.generation) panel.setAttribute('aria-busy', 'false');
    }
  };
  bindAttendanceRefresh(panel, () => { if (!state.sending && !dialog.hasAttribute('open')) state.load(); });
  return state;
}
