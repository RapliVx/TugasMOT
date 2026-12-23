import { renderTemplate } from '../../assets/js/core/templates.js';
import { renderPageIntro, renderShell } from '../../assets/js/shared/shell.js';
import { initExternalSubmitButtons } from '../../assets/js/shared/dialogs.js';
import { observeConnectedShapes } from '../../assets/js/shared/connected-shape.js';
import { attendanceRequest, attendanceCard, bindHistory, bindAttendanceRefresh, displayDate, node, pageControls } from '../../assets/js/shared/attendance.js';

const monthLabel = (value) => {
  const [year, month] = String(value || '').split('-');
  return year && month ? `${month}/${year}` : '';
};

const queryFor = (target) => {
  const query = new URLSearchParams();
  for (const key of ['month', 'page']) if (target.searchParams.has(key)) query.set(key, target.searchParams.get(key));
  return query.toString();
};

export async function renderAttendancePage(panel, url) {
  await renderShell({ pageTitle: 'Absensi Saya', activeNav: 'attendance' });
  if (!panel._attendance) {
    // Share mounting work when navigation arrives while templates are still loading.
    panel._attendance = mount(panel);
  }
  const state = await panel._attendance;
  state.url = url;
  await state.load();
}

async function mount(panel) {
  panel.replaceChildren(await renderTemplate('modules/attendance/page.html'));
  initExternalSubmitButtons(panel);
  await renderPageIntro(panel.querySelector('[data-ref="intro-slot"]'), 'Absensi Saya', 'Catat kehadiran atau ajukan izin untuk hari ini.');
  const form = panel.querySelector('[data-member-form]');
  const filters = panel.querySelector('[data-attendance-filters]');
  const filterDialog = panel.querySelector('[data-attendance-filter-dialog]');
  const filterOpen = panel.querySelector('[data-attendance-open-filter]');
  const activeWrap = panel.querySelector('[data-attendance-active-filters]');
  const message = panel.querySelector('[data-attendance-message]');
  const monthInput = filters.elements.month;
  const history = bindHistory(panel, false);
  const state = { url: new URL(window.location.href), generation: 0, date: '', sending: false, month: '' };
  const setMessage = (text, error = false) => {
    message.textContent = text;
    message.setAttribute('role', error ? 'alert' : 'status');
    message.className = `alert-banner alert-banner--${error ? 'error' : 'info'}`;
  };
  const renderPills = (month) => {
    activeWrap.replaceChildren();
    activeWrap.hidden = !month;
    if (month) activeWrap.append(node('span', `Bulan: ${monthLabel(month)}`, 'active-filter-pill'));
  };
  const apply = (data, target) => {
    if (panel.hidden || !panel.isConnected) return;
    const dateChanged = state.date && state.date !== data.server_date;
    state.date = data.server_date;
    state.month = data.month;
    monthInput.value = data.month;
    const listedMonth = target.searchParams.get('month');
    renderPills(listedMonth && listedMonth !== data.month ? listedMonth : data.month);
    panel.querySelector('[data-today-date]').textContent = `${displayDate(data.server_date)} WIB`;
    panel.querySelector('[data-today]').replaceChildren(data.today ? attendanceCard(data.today, { history }) : node('p', 'Belum Absen', 'field-hint'));
    form.hidden = Boolean(data.today);
    if (dateChanged) {
      form.reset();
      form.querySelector('[data-reason-wrap]').hidden = true;
      form.elements.reason.required = false;
      setMessage('Hari sudah berganti. Silakan isi absensi untuk tanggal baru.');
    }
    const list = panel.querySelector('[data-attendance-list]');
    list.replaceChildren(...data.entries.map((entry) => attendanceCard(entry, { history })));
    if (!data.entries.length) list.append(node('p', 'Belum ada absensi pada bulan ini.', 'empty-state'));
    observeConnectedShapes(list);
    pageControls(panel, data, target);
  };
  form.addEventListener('change', () => {
    const leave = form.elements.type.value === 'leave';
    form.querySelector('[data-reason-wrap]').hidden = !leave;
    form.elements.reason.required = leave;
  });
  filterOpen.addEventListener('click', () => {
    monthInput.value = state.month || monthInput.value;
    filterDialog.show();
  });
  filterDialog.querySelectorAll('[data-close-dialog]').forEach((button) => button.addEventListener('click', () => filterDialog.close()));
  filterDialog.addEventListener('cancel', () => filterDialog.close());
  filters.addEventListener('submit', (event) => {
    event.preventDefault();
    if (!filters.reportValidity()) return;
    filterDialog.close();
    const target = monthInput.value ? `/attendance?month=${encodeURIComponent(monthInput.value)}` : '/attendance';
    window.history.pushState({}, '', target);
    state.url = new URL(target, window.location.origin);
    state.load();
  });
  state.load = async () => {
    const request = ++state.generation;
    const target = new URL(state.url);
    const endpoint = `/api/attendance?${queryFor(target)}`;
    const run = (data) => { if (request === state.generation) apply(data, target); };
    panel.setAttribute('aria-busy', 'true');
    try {
      run(await attendanceRequest(endpoint));
    } catch (error) {
      if (request === state.generation && !panel.hidden) setMessage(error.message, true);
    } finally {
      if (request === state.generation) panel.setAttribute('aria-busy', 'false');
    }
  };
  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (state.sending || !state.date || !form.reportValidity()) return;
    state.sending = true;
    const expectedDate = state.date;
    const submit = form.querySelector('[data-submit-form]');
    submit.disabled = true;
    setMessage('Menyimpan absensi...');
    try {
      const data = await attendanceRequest('/api/attendance', { method: 'POST', body: {
        attendance_date: expectedDate, type: form.elements.type.value, reason: form.elements.reason.value,
      } });
      setMessage(data.message);
      await state.load();
    } catch (error) {
      setMessage(error.message, true);
      // Reload after a duplicate or a date rollover, but never automatically resubmit for a new day.
      if ([409, 422].includes(error.status)) await state.load();
    } finally {
      state.sending = false;
      submit.disabled = false;
    }
  });
  bindAttendanceRefresh(panel, () => {
    if (!state.sending && !filterDialog.hasAttribute('open')) state.load();
  });
  return state;
}
