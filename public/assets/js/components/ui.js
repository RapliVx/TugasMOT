import { apiRequest } from '../core/api.js';
import { ref, renderTemplate } from '../core/templates.js';
import { observeConnectedShapes } from '../shared/connected-shape.js';
import { initFileDropzone } from '../shared/file-dropzone.js';

const STATUS_LABELS = {
  pending: 'Menunggu',
  approved: 'Disetujui',
  revision: 'Perlu Revisi',
  rejected: 'Ditolak',
  deleted: 'Dihapus',
  draft: 'Draf',
  pending_supervisor: 'Menunggu Pembimbing',
  completed: 'Sah / Selesai',
};

export function statusLabelId(value) {
  return STATUS_LABELS[value] || value || '';
}

function initialsOf(name) {
  const parts = String(name || '').trim().split(/\s+/).filter(Boolean);
  if (!parts.length) return 'TM';
  if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
  return `${parts[0][0]}${parts[parts.length - 1][0]}`.toUpperCase();
}

export async function mountFileDropzone(slot, {
  id = '',
  name = '',
  accept = '',
  required = false,
  describedBy = '',
  idleTitle = 'Pilih berkas atau seret ke sini',
  idleHint = '',
  clearLabel = 'Batalkan berkas terpilih',
  onChange,
  onClear,
} = {}) {
  const frag = await renderTemplate('components/file-dropzone.html', (f) => {
    const labelEl = ref(f, 'dropzone');
    const input = ref(f, 'input');
    if (id) {
      labelEl.setAttribute('for', id);
      input.id = id;
    }
    if (name) input.name = name;
    if (accept) input.setAttribute('accept', accept);
    if (required) input.required = true;
    if (describedBy) input.setAttribute('aria-describedby', describedBy);
    ref(f, 'idle-title').textContent = idleTitle;
    ref(f, 'idle-hint').textContent = idleHint;
    const clearBtn = f.querySelector('[data-dropzone-clear]');
    if (clearBtn && clearLabel) {
      clearBtn.setAttribute('aria-label', clearLabel);
      clearBtn.setAttribute('title', clearLabel);
    }
  });
  slot.replaceChildren(frag);
  const root = slot.querySelector('.file-dropzone');
  const input = root.querySelector('input[type="file"]');
  const dropzone = initFileDropzone(root, { onChange, onClear });
  return { root, input, dropzone };
}

export async function mountPagination(slot, { ariaLabel = 'Navigasi halaman' } = {}) {
  const frag = await renderTemplate('components/pagination.html', (f) => {
    ref(f, 'nav').setAttribute('aria-label', ariaLabel);
  });
  slot.replaceChildren(frag);
  const nav = slot.querySelector('.attendance-pagination');
  const labelEl = nav.querySelector('[data-page-label]');
  const prevBtn = nav.querySelector('[data-page-prev]');
  const nextBtn = nav.querySelector('[data-page-next]');

  const update = (page, totalPages, total) => {
    const safeTotalPages = Math.max(1, Number(totalPages || 1));
    const safePage = Math.max(1, Number(page || 1));
    labelEl.textContent = `Halaman ${safePage} dari ${safeTotalPages} (${total ?? 0} catatan)`;
    const disablePrev = safePage <= 1;
    const disableNext = safePage >= safeTotalPages;
    prevBtn.disabled = disablePrev;
    prevBtn.toggleAttribute('disabled', disablePrev);
    nextBtn.disabled = disableNext;
    nextBtn.toggleAttribute('disabled', disableNext);
  };

  return { nav, labelEl, prevBtn, nextBtn, update };
}

export async function renderStatStrip(container, tiles = []) {
  const frags = await Promise.all(tiles.map((tile) => renderTemplate('components/stat-tile.html', (f) => {
    const el = ref(f, 'tile');
    if (tile.modifier) el.classList.add(`status-tile--${tile.modifier}`);
    ref(f, 'value').textContent = String(tile.value ?? 0);
    ref(f, 'label').textContent = tile.label || '';
  })));
  container.replaceChildren(...frags);
  observeConnectedShapes(container);
}

export async function renderStatusPill({ modifier = 'pending', icon = 'info', label = '' } = {}) {
  const frag = await renderTemplate('components/status-pill.html', (f) => {
    const pill = ref(f, 'pill');
    pill.className = `status-pill status-pill--${modifier}`;
    ref(f, 'icon').textContent = icon;
    ref(f, 'label').textContent = label;
  });
  return frag.firstElementChild;
}

export async function renderTodayShortcut(slot, data) {
  if (!slot) return;
  const today = data?.today;
  const status = today?.status || '';
  const isLeave = today?.type === 'leave';
  const modifier = status === 'approved'
    ? 'today-shortcut--approved'
    : status === 'rejected'
      ? 'today-shortcut--rejected'
      : status === 'pending'
        ? 'today-shortcut--pending'
        : '';
  const iconName = status === 'approved'
    ? 'check_circle'
    : status === 'rejected'
      ? 'cancel'
      : status === 'pending'
        ? 'schedule'
        : 'event_available';
  const titleText = status === 'approved'
    ? (isLeave ? 'Izin hari ini disetujui' : 'Kehadiran hari ini terkonfirmasi')
    : status === 'rejected'
      ? 'Pengajuan izin hari ini ditolak'
      : status === 'pending'
        ? (isLeave ? 'Pengajuan izin menunggu persetujuan' : 'Absensi hari ini menunggu konfirmasi')
        : 'Belum absen hari ini';
  const hintText = data?.server_date
    ? `Tanggal ${data.server_date} WIB. Ketuk untuk membuka Absensi.`
    : 'Ketuk untuk membuka Absensi.';

  const frag = await renderTemplate('components/today-shortcut.html', (f) => {
    const card = ref(f, 'card');
    card.className = `today-shortcut${modifier ? ` ${modifier}` : ''}`;
    ref(f, 'icon').textContent = iconName;
    ref(f, 'title').textContent = titleText;
    ref(f, 'hint').textContent = hintText;
  });
  slot.replaceChildren(frag);
}

export async function renderUserCard(user, { onEdit, onToggleActive, onDelete } = {}) {
  const pill = await renderStatusPill({
    modifier: user.is_active ? 'approved' : 'revision',
    icon: user.is_active ? 'check_circle' : 'block',
    label: user.is_active ? 'Aktif' : 'Nonaktif',
  });
  const frag = await renderTemplate('components/user-card.html', (f) => {
    const card = ref(f, 'card');
    card.setAttribute('headline', user.name);
    card.setAttribute('subhead', `@${user.username} | ${user.email}`);
    ref(f, 'avatar').textContent = initialsOf(user.name);
    ref(f, 'pill-slot').replaceChildren(pill);
    ref(f, 'meta').textContent = `${user.role_label} | ${user.task_count} kegiatan | ${user.attendance_count} absensi`;
    ref(f, 'last-login').textContent = `Terakhir masuk: ${user.last_login_label || '-'}`;

    const actions = ref(f, 'actions');
    const editBtn = document.createElement('m-button');
    editBtn.setAttribute('type', 'button');
    editBtn.setAttribute('variant', 'tonal');
    editBtn.textContent = 'Ubah';
    editBtn.addEventListener('click', () => onEdit?.(user));
    actions.appendChild(editBtn);

    const toggleBtn = document.createElement('m-button');
    toggleBtn.setAttribute('type', 'button');
    toggleBtn.setAttribute('variant', 'tonal');
    toggleBtn.textContent = user.is_active ? 'Nonaktifkan' : 'Aktifkan';
    toggleBtn.addEventListener('click', () => onToggleActive?.(user));
    actions.appendChild(toggleBtn);

    const delBtn = document.createElement('m-button');
    delBtn.setAttribute('type', 'button');
    delBtn.setAttribute('variant', 'tonal');
    delBtn.className = 'card-action-group__danger';
    delBtn.textContent = 'Hapus';
    delBtn.addEventListener('click', () => onDelete?.(user));
    actions.appendChild(delBtn);
  });
  return frag.firstElementChild;
}

export async function renderAnnouncementCard(item, { admin = false, onEdit, onDelete } = {}) {
  const pill = admin
    ? await renderStatusPill({
        modifier: item.is_active ? 'approved' : 'revision',
        icon: item.is_active ? 'campaign' : 'visibility_off',
        label: item.is_active ? 'Aktif' : 'Nonaktif',
      })
    : null;

  const frag = await renderTemplate('components/announcement-card.html', (f) => {
    const card = ref(f, 'card');
    if (admin) {
      card.className = `announcement-admin${item.is_active ? '' : ' announcement-admin--inactive'}`;
    }
    const titleEl = ref(f, 'title');
    titleEl.className = admin ? 'announcement-admin__title' : 'announcement-card__title';
    titleEl.textContent = item.title;

    if (pill) {
      const slot = ref(f, 'status-slot');
      slot.replaceChildren(pill);
      slot.hidden = false;
    }

    ref(f, 'meta').textContent = `${item.author_name || 'Pembimbing'} | ${item.created_at_label || ''}`;
    const bodyEl = ref(f, 'body');
    bodyEl.className = admin ? 'announcement-admin__body' : 'announcement-card__body';
    bodyEl.textContent = item.body;

    if (admin) {
      const actions = ref(f, 'actions');
      actions.hidden = false;
      const editBtn = document.createElement('m-button');
      editBtn.setAttribute('type', 'button');
      editBtn.setAttribute('variant', 'tonal');
      editBtn.textContent = 'Ubah';
      editBtn.addEventListener('click', () => onEdit?.(item));
      const delBtn = document.createElement('m-button');
      delBtn.setAttribute('type', 'button');
      delBtn.setAttribute('variant', 'tonal');
      delBtn.className = 'card-action-group__danger';
      delBtn.textContent = 'Hapus';
      delBtn.addEventListener('click', () => onDelete?.(item));
      actions.append(editBtn, delBtn);
    }
  });
  return frag.firstElementChild;
}

export async function renderAuditCard(entry) {
  const frag = await renderTemplate('components/audit-card.html', (f) => {
    ref(f, 'card').className = `audit-card audit-card--${entry.kind}`;
    const badge = ref(f, 'badge');
    badge.className = `audit-badge audit-badge--${entry.kind}`;
    badge.textContent = entry.kind === 'task' ? 'Tugas' : (entry.kind === 'visit' ? 'Kunjungan' : 'Absensi');
    const action = ref(f, 'action');
    action.className = `audit-action audit-action--${entry.action}`;
    action.textContent = entry.action_label || entry.action;
    ref(f, 'time').textContent = entry.created_at_label || '';
    ref(f, 'title').textContent = `${entry.reference} - ${entry.subject}`;

    const statusPart = entry.new_status
      ? ` | Status: ${entry.old_status && entry.old_status !== entry.new_status ? `${statusLabelId(entry.old_status)} -> ` : ''}${statusLabelId(entry.new_status)}`
      : '';
    const ownerLabel = entry.kind === 'visit' ? 'Penerbit' : 'Pemilik';
    ref(f, 'meta').textContent = `Oleh ${entry.actor_name || 'Sistem'}${entry.owner_name ? ` | ${ownerLabel}: ${entry.owner_name}` : ''}${statusPart}`;

    if (entry.note) {
      const note = ref(f, 'note');
      note.textContent = entry.note;
      note.hidden = false;
    }
  });
  return frag.firstElementChild;
}

export async function renderRecapMemberCard(member, {
  data,
  codes,
  weekdays,
  formatRate,
  rateTier,
  isExpanded,
  onToggleExpand,
  onSelectDay,
} = {}) {
  const counts = member.counts || {};
  const rate = Number(counts.attendance_rate ?? 0);
  const tier = rateTier(rate);
  const pendingTotal = counts.pending_total ?? ((counts.pending ?? 0) + (counts.izin_pending ?? 0));
  const firstWeekdayOffset = Math.max(0, (Number(data.days[0]?.weekday) || 1) - 1);

  const frag = await renderTemplate('components/recap-member-card.html', (f) => {
    ref(f, 'avatar').textContent = initialsOf(member.name);
    ref(f, 'name').textContent = member.name;
    ref(f, 'sub').textContent = `@${member.username}${member.is_active ? '' : ' (nonaktif)'}`;
    const pill = ref(f, 'rate-pill');
    pill.className = `recap-rate-pill recap-rate-pill--${tier}`;
    pill.textContent = formatRate(rate);

    const progress = ref(f, 'progress');
    progress.setAttribute('aria-valuenow', String(Math.round(rate)));
    progress.setAttribute('aria-label', `Tingkat kehadiran ${member.name}`);
    const fill = ref(f, 'progress-fill');
    fill.className = `recap-progress__fill recap-progress__fill--${tier}`;
    fill.style.width = `${Math.min(100, Math.max(0, rate))}%`;

    const stats = ref(f, 'stats');
    [
      ['Hadir', counts.hadir ?? 0, 'hadir'],
      ['Paraf', counts.signed ?? 0, 'signed'],
      ['Izin', counts.izin ?? 0, 'izin'],
      ['Menunggu', pendingTotal, 'pending'],
      ['Belum Absen', counts.alpha ?? 0, 'alpha'],
    ].forEach(([lbl, val, mod]) => {
      const item = document.createElement('div');
      item.className = `recap-stat recap-stat--${mod}`;
      const v = document.createElement('span');
      v.className = 'recap-stat__value';
      v.textContent = String(val);
      const l = document.createElement('span');
      l.className = 'recap-stat__label';
      l.textContent = lbl;
      item.append(v, l);
      stats.appendChild(item);
    });

    const calWrap = ref(f, 'cal-wrap');
    calWrap.hidden = !isExpanded;
    const cal = ref(f, 'cal');
    weekdays.forEach((wd) => {
      const h = document.createElement('span');
      h.className = 'recap-mini-cal__head';
      h.textContent = wd;
      cal.appendChild(h);
    });
    for (let i = 0; i < firstWeekdayOffset; i++) {
      const pad = document.createElement('span');
      pad.className = 'recap-mini-cal__pad';
      cal.appendChild(pad);
    }
    data.days.forEach((day, idx) => {
      const cell = member.cells[idx];
      const isToday = day.date === data.today;
      const interactive = Boolean(cell.record_id) || (cell.code !== 'kosong' && cell.code !== 'libur');
      const el = document.createElement(interactive ? 'button' : 'span');
      if (interactive) el.type = 'button';
      el.className = `recap-mini-cal__day recap-cell--${cell.code}${isToday ? ' is-today' : ''}`;
      el.title = `${day.date}: ${cell.label}`;
      const num = document.createElement('span');
      num.className = 'recap-mini-cal__num';
      num.textContent = String(day.day);
      const code = document.createElement('span');
      code.className = 'recap-mini-cal__code';
      code.textContent = codes[cell.code] || '?';
      el.append(num, code);
      if (cell.signed) {
        const dot = document.createElement('span');
        dot.className = 'recap-sig-dot';
        dot.setAttribute('aria-hidden', 'true');
        el.appendChild(dot);
      }
      if (interactive) {
        el.setAttribute('aria-label', `${member.name}, ${day.date}: ${cell.label}${cell.signed ? ', terparaf' : ''}`);
        el.addEventListener('click', () => onSelectDay?.(member, day, cell));
      }
      cal.appendChild(el);
    });

    const toggleBtn = ref(f, 'toggle-cal');
    toggleBtn.textContent = isExpanded ? 'Tutup Kalender' : 'Lihat Kalender';
    toggleBtn.addEventListener('click', () => {
      const nextOpen = calWrap.hidden;
      calWrap.hidden = !nextOpen;
      toggleBtn.textContent = nextOpen ? 'Tutup Kalender' : 'Lihat Kalender';
      onToggleExpand?.(member.id, nextOpen);
    });

    const targetDate = data.today && data.today.startsWith(data.month)
      ? data.today
      : (data.month_end || `${data.month}-01`);
    ref(f, 'journal-link').setAttribute('href', `/journal?user_id=${member.id}&date=${encodeURIComponent(targetDate)}`);
  });
  return frag.firstElementChild;
}

export async function setupTaskHistoryDialog(panel, apiBase) {
  let dialog = panel.querySelector('[data-history-dialog]');
  if (!dialog) {
    const frag = await renderTemplate('components/history-dialog.html');
    panel.appendChild(frag);
    dialog = panel.querySelector('[data-history-dialog]');
  }
  const content = dialog.querySelector('[data-history-content]');
  let generation = 0;

  dialog.querySelectorAll('[data-close-dialog]').forEach((btn) => {
    btn.addEventListener('click', () => {
      generation++;
      if (typeof dialog.close === 'function') dialog.close();
      else dialog.removeAttribute('open');
    });
  });
  dialog.addEventListener('cancel', () => { generation++; });

  return async (taskId, title = '') => {
    const current = ++generation;
    dialog.setAttribute('headline', title ? `Riwayat: ${title}` : 'Riwayat Perubahan Kegiatan');
    const loading = document.createElement('p');
    loading.textContent = 'Memuat riwayat...';
    content.replaceChildren(loading);
    dialog.show();
    try {
      const data = await apiRequest(`${apiBase}/${taskId}/history`, { noCache: true, skipDedup: true });
      if (current !== generation) return;
      const items = data.history || [];
      if (!items.length) {
        const empty = document.createElement('p');
        empty.textContent = 'Belum ada riwayat perubahan.';
        content.replaceChildren(empty);
        return;
      }
      content.replaceChildren(...items.map((log) => {
        const item = document.createElement('section');
        item.className = 'attendance-history-entry';
        const heading = document.createElement('h3');
        heading.textContent = `${log.action_label} oleh ${log.actor_name}`;
        const time = document.createElement('p');
        time.textContent = log.created_at_label || '';
        item.append(heading, time);
        if (log.old_status && log.new_status && log.old_status !== log.new_status) {
          const statusEl = document.createElement('p');
          statusEl.className = 'attendance-text';
          statusEl.textContent = `Status: ${statusLabelId(log.old_status)} -> ${statusLabelId(log.new_status)}`;
          item.appendChild(statusEl);
        }
        if (log.note) {
          const noteEl = document.createElement('p');
          noteEl.className = 'attendance-text';
          noteEl.textContent = `Catatan: ${log.note}`;
          item.appendChild(noteEl);
        }
        return item;
      }));
    } catch (error) {
      if (current === generation) {
        const errEl = document.createElement('p');
        errEl.textContent = error.message || 'Gagal memuat riwayat.';
        content.replaceChildren(errEl);
      }
    }
  };
}
