import { renderTemplate } from '../../assets/js/core/templates.js';
import { navigate } from '../../assets/js/core/state.js';
import { renderPageIntro, renderShell } from '../../assets/js/shared/shell.js';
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
  await renderPageIntro(panel.querySelector('[data-ref="intro-slot"]'), 'Absensi Anggota', 'Konfirmasi kehadiran, periksa izin, dan koreksi catatan anggota.');
  const filters = panel.querySelector('[data-attendance-filters]');
  const message = panel.querySelector('[data-attendance-message]');
  const dialog = panel.querySelector('[data-attendance-editor]');
  const form = dialog.querySelector('form');
  const editorError = dialog.querySelector('[data-editor-error]');
  const close = dialog.querySelector('[data-editor-close]');
  const add = panel.querySelector('[data-attendance-add]');
  const history = bindHistory(panel, true);
  const state = { url: new URL(window.location.href), generation: 0, data: null, editing: null, sending: false };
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
  const syncType = () => {
    const present = form.elements.type.value === 'present';
    dialog.querySelector('[data-editor-time]').hidden = !present;
    form.elements.check_in_at.required = present;
    dialog.querySelector('[data-editor-reason]').hidden = present;
    form.elements.reason.required = !present;
    const rejected = form.elements.status.querySelector('[value="rejected"]');
    rejected.disabled = present;
    if (present && form.elements.status.value === 'rejected') form.elements.status.value = 'pending';
    form.elements.admin_note.required = Boolean(state.editing?.id) || form.elements.status.value === 'rejected';
  };
  form.elements.type.addEventListener('change', syncType);
  form.elements.status.addEventListener('change', syncType);
  const edit = (entry = {}, decision = null) => {
    if (!state.data || state.sending) return;
    state.editing = entry.id ? { ...entry } : null;
    form.reset();
    editorError.hidden = true;
    const existing = Boolean(entry.id);
    dialog.setAttribute('headline', existing ? 'Koreksi Absensi' : 'Tambah Absensi');
    dialog.querySelector('[data-editor-member]').textContent = entry.member_name || '';
    dialog.querySelector('[data-editor-user]').hidden = existing;
    form.elements.user_id.disabled = existing;
    options(form.elements.user_id, state.data.members.filter((member) => Number(member.is_active)));
    if (entry.user_id) form.elements.user_id.value = entry.user_id;
    form.elements.attendance_date.value = entry.attendance_date || state.data.attendance_date;
    form.elements.attendance_date.max = state.data.server_date;
    form.elements.type.value = entry.type || 'present';
    form.elements.status.value = decision || entry.status || 'pending';
    const date = form.elements.attendance_date.value;
    form.elements.check_in_at.value = entry.check_in_at?.replace(' ', 'T') || (date === state.data.server_date ? state.data.server_now.replace(' ', 'T') : `${date}T08:00:00`);
    form.elements.reason.value = entry.reason || '';
    // Never count a previous note as the explanation for a new correction.
    form.elements.admin_note.value = '';
    syncType();
    dialog.show();
  };
  add.addEventListener('click', () => edit());
  close.addEventListener('click', () => { if (!state.sending) dialog.close(); });
  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (state.sending || !form.reportValidity()) return;
    state.sending = true;
    close.disabled = true;
    const submit = form.querySelector('[type="submit"]');
    submit.disabled = true;
    const entry = state.editing;
    const body = Object.fromEntries(new FormData(form));
    if (entry) body.version = entry.version;
    try {
      const result = await attendanceRequest(`/api/admin/attendance${entry ? `/${entry.id}` : ''}`, { method: 'POST', body });
      dialog.close();
      message.textContent = result.message;
      await state.load();
    } catch (error) {
      editorError.hidden = false;
      editorError.textContent = error.message;
      if (error.status === 409) {
        // Stale versions must be reopened from the new row, not silently retried.
        dialog.close();
        message.textContent = error.message;
        await state.load();
      }
    } finally {
      state.sending = false;
      close.disabled = false;
      submit.disabled = false;
    }
  });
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
      list.replaceChildren(...data.roster.map((entry) => attendanceCard(entry, { history, edit, decision: edit })));
      if (!data.roster.length) list.append(node('p', 'Tidak ada anggota yang sesuai filter.', 'attendance-surface'));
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
