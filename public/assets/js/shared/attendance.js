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

export function action(label, handler, variant = 'tonal') {
  const button = node('m-button', label);
  button.setAttribute('type', 'button');
  button.setAttribute('variant', variant);
  button.addEventListener('click', handler);
  return button;
}

function icon(name) {
  const element = node('span', name, 'material-symbols-outlined');
  element.setAttribute('aria-hidden', 'true');
  return element;
}

export function canSignAttendance(entry) {
  return Boolean(entry?.id && entry.version && !entry.signature_valid
    && (entry.status === 'approved' || (entry.type === 'present' && entry.status === 'pending')));
}

export function attendanceCard(entry, { history, edit, decision, sign, select } = {}) {
  const card = node('m-card', '', 'task-card attendance-card');
  card.setAttribute('variant', 'filled');
  card.setAttribute('full-width', '');
  card.setAttribute('actions-align', 'end');
  card.setAttribute('headline', entry.member_name || displayDate(entry.attendance_date));
  card.setAttribute('subhead', `${entry.id ? (entry.type === 'present' ? 'Masuk' : 'Izin') : 'Absensi anggota'} | ${displayDate(entry.attendance_date)}`);
  if (entry.member_name) {
    const avatar = node('span', entry.member_name.trim().split(/\s+/).slice(0, 2).map((part) => part[0]).join('').toUpperCase(), 'avatar-initials');
    avatar.slot = 'avatar';
    avatar.setAttribute('aria-hidden', 'true');
    card.append(avatar);
  }
  const body = node('div', '', 'task-card__body');
  if (select && canSignAttendance(entry)) {
    const pick = node('label', '', 'attendance-confirm attendance-select');
    const box = document.createElement('input');
    box.type = 'checkbox';
    box.dataset.attendanceSelect = String(entry.id);
    box.checked = Boolean(select.selected?.has?.(String(entry.id)));
    box.disabled = !box.checked && (select.selected?.size || 0) >= (select.max || 50);
    box.addEventListener('change', () => select.onChange(entry, box.checked));
    pick.append(box, node('span', 'Pilih untuk diparaf'));
    body.append(pick);
  }
  const modifier = entry.status === 'rejected' ? 'revision' : (entry.status || 'missing');
  const status = node('span', '', `status-pill status-pill--${modifier}`);
  status.append(icon(!entry.id ? 'event_busy' : entry.status === 'approved' ? 'check_circle' : entry.status === 'rejected' ? 'cancel' : 'schedule'), node('span', entry.id ? attendanceLabel(entry.type, entry.status) : 'Belum Absen'));
  body.append(status);
  if (entry.check_in_at) {
    const time = node('p', '', 'attendance-card-time');
    time.append(icon('schedule'), node('span', `Waktu masuk: ${displayDate(entry.check_in_at)}`));
    body.append(time);
  }
  if (entry.reason) body.append(node('p', `Alasan: ${entry.reason}`, 'task-card__desc attendance-text'));
  if (entry.admin_note) {
    const note = node('div', '', 'admin-note-box');
    const title = node('span', '', 'admin-note-box__title');
    title.append(icon('comment'), node('span', 'Catatan Pengurus'));
    note.append(title, node('span', entry.admin_note, 'attendance-text'));
    body.append(note);
  }
  if (entry.id) {
    const signature = node('section', '', 'attendance-signature-status');
    signature.append(node('p', entry.signature_valid ? `Disahkan oleh ${entry.signed_by_name || 'Pembimbing PKL'} | ${displayDate(entry.signed_at)}` : 'Belum disahkan dengan tanda tangan pembimbing.', 'field-hint'));
    if (entry.signature_valid && entry.signature_url) {
      const image = node('img', '', 'attendance-signature-image');
      image.src = entry.signature_url;
      image.alt = `Tanda tangan ${entry.signed_by_name || 'Pembimbing PKL'}`;
      image.loading = 'lazy';
      signature.append(image);
    }
    body.append(signature);
  }
  const actions = node('div', '', 'card-action-group');
  actions.slot = 'actions';
  actions.dataset.connected = 'row';
  if (!entry.id) {
    body.append(node('p', 'Belum ada catatan kehadiran atau izin untuk tanggal ini.', 'field-hint'));
    if (edit) actions.append(action('Catat Absensi', () => edit(entry)));
  } else {
    if (decision && entry.type === 'present') {
      const label = node('label', '', 'attendance-confirm');
      const checkbox = document.createElement('input');
      checkbox.type = 'checkbox';
      checkbox.checked = entry.status === 'approved';
      checkbox.disabled = entry.status === 'approved' && Boolean(entry.signature_valid);
      checkbox.addEventListener('change', async () => {
        const next = checkbox.checked ? 'approved' : 'pending';
        checkbox.checked = entry.status === 'approved';
        checkbox.disabled = true;
        try {
          await decision(entry, next);
        } finally {
          checkbox.disabled = false;
        }
      });
      label.append(checkbox, node('span', 'Konfirmasi hadir'));
      body.append(label);
    } else if (decision && entry.type === 'leave' && entry.status === 'pending') {
      const decisions = node('div', '', 'card-action-group attendance-decisions');
      decisions.dataset.connected = 'row';
      const reject = action('Tolak Izin', () => decision(entry, 'rejected'));
      reject.className = 'card-action-group__danger';
      decisions.append(action('Setujui Izin', () => decision(entry, 'approved')), reject);
      body.append(decisions);
    }
    if (sign && canSignAttendance(entry)) {
      const button = action('Paraf', () => sign.onSign(entry), 'filled');
      button.dataset.attendanceSign = String(entry.id);
      actions.append(button);
    }
    if (edit) actions.append(action('Edit', () => edit(entry)));
    if (history) actions.append(action('Riwayat', () => history(entry.id)));
  }
  card.append(body);
  if (actions.childElementCount) card.append(actions);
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
        item.append(node('h3', `${({ created: 'Dicatat', signed: 'Ditandatangani', updated: 'Dikoreksi', imported: 'Diimpor' })[log.action] || 'Dikoreksi'} oleh ${log.actor_name}`), node('p', displayDate(log.created_at)));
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
