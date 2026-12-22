import { apiRequest } from '../core/api.js';
import { navigate } from '../core/state.js';

export const attendanceRequest = (path, options = {}) => apiRequest(path, {
  noCache: true, skipDedup: true, cache: 'no-store', ...options,
});

export function node(tag, text = '', className = '') {
  const el = document.createElement(tag);
  el.textContent = text;
  if (className) el.className = className;
  return el;
}

export function attendanceLabel(type, status) {
  if (status === 'approved') return type === 'present' ? 'Hadir Terkonfirmasi' : 'Izin Disetujui';
  if (status === 'rejected') return 'Izin Ditolak';
  return type === 'present' ? 'Menunggu Konfirmasi' : 'Menunggu Persetujuan';
}

export function displayDate(value) {
  if (!value) return '';
  const [date, time] = value.split(' ');
  const [year, month, day] = date.split('-');
  return `${day}/${month}/${year}${time ? ` ${time} WIB` : ''}`;
}

export function action(label, handler) {
  const button = node('button', label);
  button.type = 'button';
  button.addEventListener('click', handler);
  return button;
}

export function attendanceCard(entry, { history, edit, decision } = {}) {
  const card = node('article', '', 'attendance-surface attendance-card');
  card.append(node('h3', entry.member_name || displayDate(entry.attendance_date)));
  if (!entry.id) {
    card.append(node('p', 'Belum Absen'));
    if (edit) card.append(action('Catat Absensi', () => edit(entry)));
    return card;
  }
  const status = node('span', attendanceLabel(entry.type, entry.status), `attendance-badge attendance-badge--${entry.status}`);
  card.append(status, node('p', `${entry.type === 'present' ? 'Masuk' : 'Izin'} | ${displayDate(entry.attendance_date)}`));
  if (entry.check_in_at) card.append(node('p', `Waktu masuk: ${displayDate(entry.check_in_at)}`));
  if (entry.reason) card.append(node('p', `Alasan: ${entry.reason}`, 'attendance-text'));
  if (entry.admin_note) card.append(node('p', `Catatan pengurus: ${entry.admin_note}`, 'attendance-text'));
  const actions = node('div', '', 'attendance-actions');
  if (decision && entry.type === 'present') {
    const label = node('label');
    const checkbox = document.createElement('input');
    checkbox.type = 'checkbox';
    checkbox.checked = entry.status === 'approved';
    checkbox.addEventListener('change', () => {
      const next = checkbox.checked ? 'approved' : 'pending';
      checkbox.checked = entry.status === 'approved';
      decision(entry, next);
    });
    label.append(checkbox, document.createTextNode(' Konfirmasi hadir'));
    actions.append(label);
  } else if (decision && entry.type === 'leave' && entry.status === 'pending') {
    actions.append(action('Setujui Izin', () => decision(entry, 'approved')), action('Tolak Izin', () => decision(entry, 'rejected')));
  }
  if (edit) actions.append(action('Edit', () => edit(entry)));
  if (history) actions.append(action('Riwayat', () => history(entry.id)));
  card.append(actions);
  return card;
}

export function bindHistory(panel, admin) {
  const dialog = panel.querySelector('[data-attendance-history]');
  const content = dialog.querySelector('[data-history-content]');
  let generation = 0;
  const close = () => { generation++; dialog.close(); };
  dialog.querySelector('[data-history-close]').addEventListener('click', close);
  dialog.addEventListener('close', () => { generation++; });
  return async (id) => {
    const request = ++generation;
    content.replaceChildren(node('p', 'Memuat riwayat...'));
    dialog.show();
    try {
      const data = await attendanceRequest(`${admin ? '/api/admin/attendance' : '/api/attendance'}/${id}/history`);
      if (request !== generation || panel.hidden || !panel.isConnected) return;
      const fields = { attendance_date: 'Tanggal', type: 'Jenis', status: 'Keputusan', check_in_at: 'Waktu masuk', reason: 'Alasan', admin_note: 'Catatan' };
      const value = (key, val, snapshot) => {
        if (key === 'type') return val === 'present' ? 'Masuk' : 'Izin';
        if (key === 'status') return attendanceLabel(snapshot.type, val);
        return val || 'Kosong';
      };
      content.replaceChildren(...data.history.map((log) => {
        const item = node('section', '', 'attendance-history-entry');
        item.append(node('h3', `${log.action === 'created' ? 'Dicatat' : 'Dikoreksi'} oleh ${log.actor_name}`), node('p', displayDate(log.created_at)));
        for (const [key, label] of Object.entries(fields)) {
          if (!log.before_data || log.before_data[key] !== log.after_data[key]) {
            const before = log.before_data ? `${value(key, log.before_data[key], log.before_data)} → ` : '';
            item.append(node('p', `${label}: ${before}${value(key, log.after_data[key], log.after_data)}`, 'attendance-text'));
          }
        }
        return item;
      }));
      if (!data.history.length) content.append(node('p', 'Belum ada riwayat.'));
    } catch (error) {
      if (request === generation) content.replaceChildren(node('p', error.message));
    }
  };
}

export function pageControls(panel, data, url) {
  const page = data.page;
  const totalPages = Math.max(1, Math.ceil(data.total / data.per_page));
  panel.querySelector('[data-page-label]').textContent = `Halaman ${page} dari ${totalPages} (${data.total} catatan)`;
  const prev = panel.querySelector('[data-page-prev]');
  const next = panel.querySelector('[data-page-next]');
  prev.disabled = page <= 1;
  next.disabled = page >= totalPages;
  const turn = (value) => {
    const target = new URL(url);
    target.searchParams.set('page', String(value));
    navigate(target.pathname + target.search);
  };
  prev.onclick = () => turn(page - 1);
  next.onclick = () => turn(page + 1);
}

export function bindAttendanceRefresh(panel, refresh) {
  // Retained tab panels must not leak timers/listeners after logout or role changes.
  const active = () => panel.isConnected && !panel.hidden && document.visibilityState === 'visible';
  const visibility = () => { if (active()) refresh(); };
  document.addEventListener('visibilitychange', visibility);
  window.addEventListener('focus', visibility);
  const timer = window.setInterval(() => {
    if (!panel.isConnected) {
      clearInterval(timer);
      document.removeEventListener('visibilitychange', visibility);
      window.removeEventListener('focus', visibility);
    } else if (active()) {
      refresh();
    }
  }, 30_000);
}
