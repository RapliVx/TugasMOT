import { apiRequest, getCachedResponse } from '../../assets/js/core/api.js';
import { renderTemplate } from '../../assets/js/core/templates.js';
import { todayMonthJakarta } from '../../assets/js/shared/attendance.js';
import { observeConnectedShapes } from '../../assets/js/shared/connected-shape.js';
import { bindFilterChips, createFilterStore, populateSelectOptions, syncFilterChips } from '../../assets/js/shared/filters.js';
import { renderPageIntro, renderShell } from '../../assets/js/shared/shell.js';
import { renderEmptyState } from '../../assets/js/shared/task-list.js';

const CODES = {
  hadir: 'H',
  pending: 'P',
  izin: 'I',
  izin_pending: 'IP',
  alpha: 'A',
  libur: '-',
  kosong: '·',
};

const WEEKDAYS = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];
const LONG_MONTHS = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

function todayMonth() {
  return todayMonthJakarta();
}

function shiftMonth(ym, delta) {
  const [y, m] = String(ym || todayMonth()).split('-').map(Number);
  const dt = new Date(Date.UTC(y || 2026, (m || 1) - 1 + delta, 1));
  return `${dt.getUTCFullYear()}-${String(dt.getUTCMonth() + 1).padStart(2, '0')}`;
}

function formatLongDate(ymd) {
  const parts = String(ymd || '').split('-').map(Number);
  if (parts.length !== 3 || parts.some((n) => !Number.isFinite(n))) return ymd || '';
  return `${parts[2]} ${LONG_MONTHS[parts[1] - 1] || parts[1]} ${parts[0]}`;
}

function formatRate(val) {
  return `${Number(val || 0).toLocaleString('id-ID', { minimumFractionDigits: 1, maximumFractionDigits: 1 })}%`;
}

function rateTier(rate) {
  const n = Number(rate || 0);
  if (n >= 80) return 'high';
  if (n >= 60) return 'mid';
  return 'low';
}

function initialsOf(name) {
  const parts = String(name || '').trim().split(/\s+/).filter(Boolean);
  if (!parts.length) return 'SW';
  if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
  return `${parts[0][0]}${parts[parts.length - 1][0]}`.toUpperCase();
}

function pillModifierFor(code) {
  if (code === 'hadir') return 'approved';
  if (code === 'izin') return 'info';
  if (code === 'pending' || code === 'izin_pending') return 'pending';
  if (code === 'alpha') return 'revision';
  return 'pending';
}

export async function renderAdminRecapPage(panel, url) {
  await renderShell({ pageTitle: 'Rekap Absensi', activeNav: 'recap' });

  if (!panel.dataset.mounted) {
    panel.dataset.mounted = '1';
    panel.replaceChildren(await renderTemplate('modules/admin-recap/page.html'));

    await renderPageIntro(
      panel.querySelector('[data-ref="intro-slot"]'),
      'Rekap Absensi Bulanan',
      'Ringkasan kehadiran, status paraf, dan rincian harian siswa dalam satu bulan.'
    );

    const prevBtn = panel.querySelector('[data-recap-prev]');
    const nextBtn = panel.querySelector('[data-recap-next]');
    const todayBtn = panel.querySelector('[data-recap-today]');
    const monthInput = panel.querySelector('[data-recap-month]');
    const memberSelect = panel.querySelector('[data-recap-member-select]');
    const exportLink = panel.querySelector('[data-recap-export]');
    const printLink = panel.querySelector('[data-recap-print]');
    const conditionChips = panel.querySelector('[data-recap-condition-chips]');
    const sortSelect = panel.querySelector('[data-recap-sort]');
    const workdaysToggle = panel.querySelector('[data-recap-workdays-only]');
    const viewButtons = [...panel.querySelectorAll('[data-recap-view]')];
    const loadingBar = panel.querySelector('[data-ref="loading-bar"]');
    const messageEl = panel.querySelector('[data-recap-message]');
    const kpiEl = panel.querySelector('[data-recap-kpi]');
    const matrixWrap = panel.querySelector('[data-recap-matrix-wrap]');
    const tableEl = panel.querySelector('[data-recap-table]');
    const cardsEl = panel.querySelector('[data-recap-cards]');
    const hintEl = panel.querySelector('[data-recap-hint]');

    const cellDialog = panel.querySelector('[data-recap-cell-dialog]');
    const cellStudentEl = panel.querySelector('[data-recap-cell-student]');
    const cellDateEl = panel.querySelector('[data-recap-cell-date]');
    const cellPillEl = panel.querySelector('[data-recap-cell-pill]');
    const cellCheckinRow = panel.querySelector('[data-recap-cell-checkin-row]');
    const cellCheckinEl = panel.querySelector('[data-recap-cell-checkin]');
    const cellSigRow = panel.querySelector('[data-recap-cell-sig-row]');
    const cellSigEl = panel.querySelector('[data-recap-cell-sig]');
    const cellReasonRow = panel.querySelector('[data-recap-cell-reason-row]');
    const cellReasonEl = panel.querySelector('[data-recap-cell-reason]');
    const cellNoteRow = panel.querySelector('[data-recap-cell-note-row]');
    const cellNoteEl = panel.querySelector('[data-recap-cell-note]');
    const cellJournalLink = panel.querySelector('[data-recap-cell-journal]');
    const cellAttendanceLink = panel.querySelector('[data-recap-cell-attendance]');
    const cellCloseBtn = panel.querySelector('[data-recap-cell-close]');

    const recapStore = createFilterStore({
      basePath: '/admin/recap',
      schema: {
        month: { default: '' },
        user_id: { default: '' },
      },
    });

    let generation = 0;
    let filters = { month: todayMonth(), user_id: '' };
    let latestData = null;
    let condition = 'all';
    let sortMode = 'name';
    let workdaysOnly = false;
    let userPickedView = false;
    let viewMode = window.innerWidth < 720 ? 'cards' : 'matrix';
    const expandedCards = new Set();

    const setMessage = (text, variant = 'error') => {
      if (!text) {
        messageEl.hidden = true;
        messageEl.textContent = '';
        return;
      }
      messageEl.textContent = text;
      messageEl.className = `alert-banner alert-banner--${variant}`;
      messageEl.hidden = false;
    };

    const syncViewButtons = () => {
      viewButtons.forEach((btn) => {
        const active = btn.getAttribute('data-recap-view') === viewMode;
        btn.setAttribute('variant', active ? 'filled' : 'tonal');
        btn.setAttribute('aria-pressed', String(active));
      });
      matrixWrap.hidden = viewMode !== 'matrix';
      cardsEl.hidden = viewMode !== 'cards';
    };

    const syncMonthControls = () => {
      const current = todayMonth();
      monthInput.max = current;
      monthInput.value = filters.month;
      const atMax = filters.month >= current;
      const atCurrent = filters.month === current;
      nextBtn.disabled = atMax;
      nextBtn.toggleAttribute('disabled', atMax);
      todayBtn.disabled = atCurrent;
      todayBtn.toggleAttribute('disabled', atCurrent);
    };

    const renderMemberOptions = (members = []) => {
      populateSelectOptions(memberSelect, members, {
        emptyLabel: 'Semua siswa',
        value: filters.user_id || '',
        getLabel: (member) => `${member.name}${member.is_active ? '' : ' (nonaktif)'}`,
        fallbackPrefix: 'Siswa',
      });
    };

    const buildUrl = () => recapStore.buildUrl(filters);

    const openCellDetail = (member, day, cell) => {
      cellStudentEl.textContent = `${member.name} (@${member.username})`;
      const weekdayName = WEEKDAYS[(Number(day.weekday) || 1) - 1] || '';
      cellDateEl.textContent = `${weekdayName ? `${weekdayName}, ` : ''}${formatLongDate(day.date)}`;

      cellPillEl.className = `status-pill status-pill--${pillModifierFor(cell.code)}`;
      cellPillEl.textContent = cell.label || cell.code;

      if (cell.check_in_at) {
        cellCheckinEl.textContent = cell.check_in_at;
        cellCheckinRow.hidden = false;
      } else {
        cellCheckinRow.hidden = true;
      }

      if (cell.signed) {
        cellSigEl.textContent = `Terparaf oleh ${cell.signer_name || 'Pembimbing PKL'}${cell.signed_at ? ` (${cell.signed_at})` : ''}`;
        cellSigRow.hidden = false;
      } else if (cell.code === 'hadir' || cell.code === 'pending') {
        cellSigEl.textContent = 'Belum diparaf';
        cellSigRow.hidden = false;
      } else {
        cellSigRow.hidden = true;
      }

      if (cell.reason) {
        cellReasonEl.textContent = cell.reason;
        cellReasonRow.hidden = false;
      } else {
        cellReasonRow.hidden = true;
      }

      if (cell.admin_note) {
        cellNoteEl.textContent = cell.admin_note;
        cellNoteRow.hidden = false;
      } else {
        cellNoteRow.hidden = true;
      }

      const journalParams = new URLSearchParams({ date: day.date, user_id: String(member.id) });
      cellJournalLink.setAttribute('href', `/journal?${journalParams}`);
      const attParams = new URLSearchParams({ attendance_date: day.date });
      cellAttendanceLink.setAttribute('href', `/admin/attendance?${attParams}`);
      cellDialog.show();
    };

    cellCloseBtn.addEventListener('click', () => cellDialog.close?.());
    [cellJournalLink, cellAttendanceLink].forEach((link) => {
      link.addEventListener('click', () => cellDialog.close?.());
    });

    const getVisibleMembers = (data) => {
      let list = [...(data.members || [])];
      if (condition === 'has_alpha') {
        list = list.filter((m) => (m.counts?.alpha ?? 0) > 0);
      } else if (condition === 'has_pending') {
        list = list.filter((m) => (m.counts?.pending_total ?? ((m.counts?.pending ?? 0) + (m.counts?.izin_pending ?? 0))) > 0);
      } else if (condition === 'low_rate') {
        list = list.filter((m) => (m.counts?.effective_days ?? 0) > 0 && Number(m.counts?.attendance_rate ?? 0) < 80);
      }

      list.sort((a, b) => {
        if (sortMode === 'rate_asc') {
          return Number(a.counts?.attendance_rate ?? 0) - Number(b.counts?.attendance_rate ?? 0) || a.name.localeCompare(b.name, 'id');
        }
        if (sortMode === 'alpha_desc') {
          return Number(b.counts?.alpha ?? 0) - Number(a.counts?.alpha ?? 0) || a.name.localeCompare(b.name, 'id');
        }
        if (sortMode === 'pending_desc') {
          const ap = Number(a.counts?.pending_total ?? 0);
          const bp = Number(b.counts?.pending_total ?? 0);
          return bp - ap || a.name.localeCompare(b.name, 'id');
        }
        return a.name.localeCompare(b.name, 'id');
      });
      return list;
    };

    const renderKpi = (data) => {
      const summary = data.summary || {};
      const rate = Number(summary.attendance_rate ?? 0);
      const rateMod = rate >= 80 ? 'approved' : (rate >= 60 ? 'pending' : 'attention');
      const tiles = [
        { label: 'Kehadiran', value: formatRate(rate), modifier: (summary.effective_slots ?? 0) > 0 ? rateMod : '' },
        { label: `Hadir (${summary.signed ?? 0} paraf)`, value: String(summary.hadir ?? 0), modifier: 'approved' },
        { label: 'Izin', value: String(summary.izin ?? 0), modifier: 'info' },
        { label: 'Menunggu', value: String(summary.pending ?? 0), modifier: (summary.pending ?? 0) > 0 ? 'pending' : '' },
        { label: 'Belum Absen', value: String(summary.alpha ?? 0), modifier: (summary.alpha ?? 0) > 0 ? 'attention' : '' },
      ];
      kpiEl.replaceChildren(...tiles.map((tile) => {
        const el = document.createElement('div');
        el.className = `status-tile${tile.modifier ? ` status-tile--${tile.modifier}` : ''}`;
        const value = document.createElement('span');
        value.className = 'status-tile__value';
        value.textContent = tile.value;
        const label = document.createElement('span');
        label.className = 'status-tile__label';
        label.textContent = tile.label;
        el.append(value, label);
        return el;
      }));
      observeConnectedShapes(kpiEl);
    };

    const renderMatrix = (data, visibleMembers) => {
      tableEl.replaceChildren();
      const visibleDays = data.days
        .map((day, index) => ({ day, index }))
        .filter(({ day }) => !workdaysOnly || (!day.is_weekend && !day.is_holiday));

      const head = document.createElement('thead');
      const headRow = document.createElement('tr');
      const memberTh = document.createElement('th');
      memberTh.className = 'recap-table__member';
      memberTh.scope = 'col';
      memberTh.textContent = 'Siswa';
      headRow.appendChild(memberTh);

      visibleDays.forEach(({ day }) => {
        const th = document.createElement('th');
        th.scope = 'col';
        const isToday = day.date === data.today;
        th.className = `recap-table__day${day.is_weekend ? ' is-weekend' : ''}${day.is_holiday ? ' is-holiday' : ''}${isToday ? ' is-today' : ''}`;
        th.title = day.holiday_name ? `${day.date} - ${day.holiday_name}` : (day.is_weekend ? `${day.date} - Akhir pekan` : day.date);

        const wd = document.createElement('span');
        wd.className = 'recap-table__day-weekday';
        wd.textContent = WEEKDAYS[(Number(day.weekday) || 1) - 1] || '';
        const num = document.createElement('span');
        num.className = 'recap-table__day-num';
        num.textContent = String(day.day);
        th.append(wd, num);
        headRow.appendChild(th);
      });

      [
        ['H', 'Hadir terkonfirmasi'],
        ['I', 'Izin disetujui'],
        ['P', 'Menunggu (Hadir + Izin)'],
        ['A', 'Belum absen / ditolak'],
        ['Paraf', 'Jumlah kehadiran terparaf'],
        ['%', 'Persentase kehadiran'],
      ].forEach(([label, tip]) => {
        const th = document.createElement('th');
        th.scope = 'col';
        th.className = `recap-table__sum${label === '%' ? ' recap-table__sum--rate' : ''}${label === 'Paraf' ? ' recap-table__sum--paraf' : ''}`;
        th.textContent = label;
        th.title = tip;
        headRow.appendChild(th);
      });
      head.appendChild(headRow);

      const body = document.createElement('tbody');
      if (!visibleMembers.length) {
        const tr = document.createElement('tr');
        const td = document.createElement('td');
        td.colSpan = visibleDays.length + 7;
        td.className = 'recap-table__empty';
        td.textContent = condition !== 'all'
          ? 'Tidak ada siswa yang sesuai filter kondisi saat ini.'
          : 'Tidak ada siswa untuk ditampilkan pada bulan ini.';
        tr.appendChild(td);
        body.appendChild(tr);
      }

      visibleMembers.forEach((member) => {
        const tr = document.createElement('tr');
        const nameTh = document.createElement('th');
        nameTh.scope = 'row';
        nameTh.className = 'recap-table__member';
        const nameText = document.createElement('span');
        nameText.textContent = member.name;
        const subText = document.createElement('span');
        subText.className = 'recap-table__sub';
        subText.textContent = `@${member.username}${member.is_active ? '' : ' (nonaktif)'}`;
        nameTh.append(nameText, subText);
        tr.appendChild(nameTh);

        visibleDays.forEach(({ day, index }) => {
          const cell = member.cells[index];
          const isToday = day.date === data.today;
          const td = document.createElement('td');
          td.className = `recap-cell recap-cell--${cell.code}${day.is_weekend ? ' is-weekend' : ''}${day.is_holiday ? ' is-holiday' : ''}${isToday ? ' is-today' : ''}`;

          const interactive = Boolean(cell.record_id) || (cell.code !== 'kosong' && cell.code !== 'libur');
          if (interactive) {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'recap-cell-btn';
            btn.setAttribute('aria-label', `${member.name}, ${day.date}: ${cell.label}${cell.signed ? ', terparaf' : ''}`);
            btn.title = `${day.date}: ${cell.label}${cell.signed ? ` (Terparaf: ${cell.signer_name || 'Pembimbing'})` : ''}`;
            const codeEl = document.createElement('span');
            codeEl.textContent = CODES[cell.code] || '?';
            btn.appendChild(codeEl);
            if (cell.signed) {
              const dot = document.createElement('span');
              dot.className = 'recap-sig-dot';
              dot.setAttribute('aria-hidden', 'true');
              btn.appendChild(dot);
            }
            btn.addEventListener('click', () => openCellDetail(member, day, cell));
            td.appendChild(btn);
          } else {
            td.textContent = CODES[cell.code] || '?';
            td.title = `${day.date}: ${cell.label}`;
          }
          tr.appendChild(td);
        });

        const counts = member.counts || {};
        const pendingTotal = counts.pending_total ?? ((counts.pending ?? 0) + (counts.izin_pending ?? 0));
        [counts.hadir ?? 0, counts.izin ?? 0, pendingTotal, counts.alpha ?? 0, counts.signed ?? 0].forEach((val) => {
          const td = document.createElement('td');
          td.className = 'recap-table__sum';
          td.textContent = String(val);
          tr.appendChild(td);
        });
        const rateTd = document.createElement('td');
        const rate = Number(counts.attendance_rate ?? 0);
        rateTd.className = `recap-table__sum recap-table__sum--rate recap-rate--${rateTier(rate)}`;
        rateTd.textContent = formatRate(rate);
        tr.appendChild(rateTd);
        body.appendChild(tr);
      });

      tableEl.append(head, body);

      if (visibleMembers.length > 1) {
        const t = { hadir: 0, izin: 0, pending: 0, alpha: 0, signed: 0, effective: 0 };
        visibleMembers.forEach((m) => {
          const c = m.counts || {};
          t.hadir += Number(c.hadir ?? 0);
          t.izin += Number(c.izin ?? 0);
          t.pending += Number(c.pending_total ?? ((c.pending ?? 0) + (c.izin_pending ?? 0)));
          t.alpha += Number(c.alpha ?? 0);
          t.signed += Number(c.signed ?? 0);
          t.effective += Number(c.effective_days ?? 0);
        });
        const avgRate = t.effective > 0 ? Math.round((t.hadir / t.effective) * 1000) / 10 : 0;
        const foot = document.createElement('tfoot');
        const fr = document.createElement('tr');
        const fh = document.createElement('th');
        fh.scope = 'row';
        fh.className = 'recap-table__member';
        fh.textContent = 'Total / Rata-rata';
        fr.appendChild(fh);

        if (visibleDays.length > 0) {
          const noteTd = document.createElement('td');
          noteTd.colSpan = visibleDays.length;
          noteTd.className = 'recap-table__foot-note';
          noteTd.textContent = `Menampilkan ${visibleMembers.length} siswa`;
          fr.appendChild(noteTd);
        }
        [t.hadir, t.izin, t.pending, t.alpha, t.signed].forEach((val) => {
          const td = document.createElement('td');
          td.className = 'recap-table__sum';
          td.textContent = String(val);
          fr.appendChild(td);
        });
        const avgTd = document.createElement('td');
        avgTd.className = `recap-table__sum recap-table__sum--rate recap-rate--${rateTier(avgRate)}`;
        avgTd.textContent = formatRate(avgRate);
        fr.appendChild(avgTd);
        foot.appendChild(fr);
        tableEl.appendChild(foot);
      }
    };

    const renderCards = async (data, visibleMembers) => {
      cardsEl.replaceChildren();
      if (!visibleMembers.length) {
        await renderEmptyState(cardsEl, {
          icon: 'calendar_view_month',
          title: condition !== 'all' ? 'Tidak ada siswa sesuai filter' : 'Belum ada data rekap',
          body: condition !== 'all'
            ? 'Ubah filter kondisi siswa untuk menampilkan daftar lengkap.'
            : 'Belum ada siswa yang ditampilkan pada bulan ini.',
        });
        return;
      }

      const autoExpand = visibleMembers.length === 1;
      const firstWeekdayOffset = Math.max(0, (Number(data.days[0]?.weekday) || 1) - 1);

      visibleMembers.forEach((member) => {
        const counts = member.counts || {};
        const rate = Number(counts.attendance_rate ?? 0);
        const tier = rateTier(rate);
        const pendingTotal = counts.pending_total ?? ((counts.pending ?? 0) + (counts.izin_pending ?? 0));
        const isExpanded = autoExpand || expandedCards.has(member.id);

        const card = document.createElement('article');
        card.className = 'recap-member-card';

        const top = document.createElement('div');
        top.className = 'recap-member-card__head';
        const avatar = document.createElement('span');
        avatar.className = 'avatar-initials';
        avatar.setAttribute('aria-hidden', 'true');
        avatar.textContent = initialsOf(member.name);
        const info = document.createElement('div');
        info.className = 'recap-member-card__info';
        const title = document.createElement('h3');
        title.className = 'recap-member-card__name';
        title.textContent = member.name;
        const sub = document.createElement('p');
        sub.className = 'recap-member-card__sub';
        sub.textContent = `@${member.username}${member.is_active ? '' : ' (nonaktif)'}`;
        info.append(title, sub);
        const pill = document.createElement('span');
        pill.className = `recap-rate-pill recap-rate-pill--${tier}`;
        pill.textContent = formatRate(rate);
        top.append(avatar, info, pill);

        const progressWrap = document.createElement('div');
        progressWrap.className = 'recap-progress';
        progressWrap.setAttribute('role', 'progressbar');
        progressWrap.setAttribute('aria-valuenow', String(Math.round(rate)));
        progressWrap.setAttribute('aria-valuemin', '0');
        progressWrap.setAttribute('aria-valuemax', '100');
        progressWrap.setAttribute('aria-label', `Tingkat kehadiran ${member.name}`);
        const progressBar = document.createElement('span');
        progressBar.className = `recap-progress__fill recap-progress__fill--${tier}`;
        progressBar.style.width = `${Math.min(100, Math.max(0, rate))}%`;
        progressWrap.appendChild(progressBar);

        const stats = document.createElement('div');
        stats.className = 'recap-stat-row';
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

        const calWrap = document.createElement('div');
        calWrap.className = 'recap-mini-cal-wrap';
        calWrap.hidden = !isExpanded;

        const calHead = document.createElement('div');
        calHead.className = 'recap-mini-cal';
        WEEKDAYS.forEach((wd) => {
          const h = document.createElement('span');
          h.className = 'recap-mini-cal__head';
          h.textContent = wd;
          calHead.appendChild(h);
        });
        for (let i = 0; i < firstWeekdayOffset; i++) {
          const empty = document.createElement('span');
          empty.className = 'recap-mini-cal__pad';
          calHead.appendChild(empty);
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
          code.textContent = CODES[cell.code] || '?';
          el.append(num, code);
          if (cell.signed) {
            const dot = document.createElement('span');
            dot.className = 'recap-sig-dot';
            dot.setAttribute('aria-hidden', 'true');
            el.appendChild(dot);
          }
          if (interactive) {
            el.setAttribute('aria-label', `${member.name}, ${day.date}: ${cell.label}${cell.signed ? ', terparaf' : ''}`);
            el.addEventListener('click', () => openCellDetail(member, day, cell));
          }
          calHead.appendChild(el);
        });
        calWrap.appendChild(calHead);

        const actions = document.createElement('div');
        actions.className = 'card-action-group recap-member-card__actions';
        actions.dataset.connected = 'row';
        const toggleBtn = document.createElement('m-button');
        toggleBtn.setAttribute('type', 'button');
        toggleBtn.setAttribute('variant', 'tonal');
        toggleBtn.textContent = isExpanded ? 'Tutup Kalender' : 'Lihat Kalender';
        toggleBtn.addEventListener('click', () => {
          const open = !calWrap.hidden;
          calWrap.hidden = open;
          if (open) expandedCards.delete(member.id);
          else expandedCards.add(member.id);
          toggleBtn.textContent = open ? 'Lihat Kalender' : 'Tutup Kalender';
        });
        const journalBtn = document.createElement('a');
        journalBtn.className = 'btn-link btn-link--tonal';
        const targetDate = data.today && data.today.startsWith(data.month) ? data.today : (data.month_end || `${data.month}-01`);
        journalBtn.setAttribute('href', `/journal?user_id=${member.id}&date=${encodeURIComponent(targetDate)}`);
        journalBtn.setAttribute('data-link', '');
        const jIcon = document.createElement('span');
        jIcon.className = 'material-symbols-outlined';
        jIcon.setAttribute('aria-hidden', 'true');
        jIcon.textContent = 'menu_book';
        const jLabel = document.createElement('span');
        jLabel.textContent = 'Catatan Harian';
        journalBtn.append(jIcon, jLabel);
        actions.append(toggleBtn, journalBtn);

        card.append(top, progressWrap, stats, actions, calWrap);
        cardsEl.appendChild(card);
      });
      observeConnectedShapes(cardsEl);
    };

    const renderAll = async () => {
      if (!latestData) return;
      syncViewButtons();
      renderKpi(latestData);
      const visibleMembers = getVisibleMembers(latestData);
      if (viewMode === 'matrix') {
        renderMatrix(latestData, visibleMembers);
      } else {
        await renderCards(latestData, visibleMembers);
      }
      const summary = latestData.summary || {};
      const holidayCount = Object.keys(latestData.holidays || {}).length;
      hintEl.textContent = `Menampilkan ${visibleMembers.length} dari ${(latestData.members || []).length} siswa pada ${latestData.label}. `
        + `Hari kerja efektif: ${summary.working_days_elapsed ?? 0}/${summary.working_days_total ?? 0} hari. `
        + `${holidayCount} hari libur tercatat.`
        + (latestData.skip_off_days ? ' Pengaturan saat ini melewati akhir pekan dan hari libur pada roster/ekspor.' : '');
    };

    const applyData = async (data) => {
      latestData = data;
      syncMonthControls();
      renderMemberOptions(data.all_members || data.members || []);

      const exportParams = new URLSearchParams({
        report: 'attendance',
        date_from: `${data.month}-01`,
        date_to: data.month_end > data.today ? data.today : (data.month_end || data.today),
      });
      if (filters.user_id) exportParams.set('user_id', filters.user_id);
      exportLink.setAttribute('href', `/admin/export?${exportParams}`);

      setMessage('');
      await renderAll();
    };

    const load = async (nextFilters, { push = false, forceRefresh = false } = {}) => {
      const targetMonth = nextFilters.month || filters.month || todayMonth();
      const clampedMonth = targetMonth > todayMonth() ? todayMonth() : targetMonth;
      filters = { ...filters, ...nextFilters, month: clampedMonth };
      const request = ++generation;

      const params = new URLSearchParams({ month: filters.month });
      if (filters.user_id) params.set('user_id', filters.user_id);
      printLink.setAttribute('href', `/admin/attendance/recap/print?${params}`);
      syncMonthControls();

      const nextPath = buildUrl();
      if (push) window.history.pushState({}, '', nextPath);
      else if (nextPath !== window.location.pathname + window.location.search) window.history.replaceState({}, '', nextPath);

      const endpoint = `/api/admin/attendance/recap?${params}`;
      const cached = forceRefresh ? null : getCachedResponse(endpoint);
      if (cached?.data) {
        await applyData(cached.data);
        if (cached.isFresh) return;
        apiRequest(endpoint).then((fresh) => { if (request === generation && !panel.hidden) return applyData(fresh); }).catch(() => {});
        return;
      }

      if (loadingBar) loadingBar.hidden = false;
      setMessage('');
      try {
        const data = await apiRequest(endpoint);
        if (request !== generation || panel.hidden) return;
        await applyData(data);
      } catch (error) {
        if (request === generation && !panel.hidden) {
          setMessage(error.message || 'Gagal memuat rekap absensi.');
        }
      } finally {
        if (request === generation && loadingBar) loadingBar.hidden = true;
      }
    };

    prevBtn.addEventListener('click', () => load({ month: shiftMonth(filters.month, -1) }, { push: true }));
    nextBtn.addEventListener('click', () => {
      const next = shiftMonth(filters.month, 1);
      if (next <= todayMonth()) load({ month: next }, { push: true });
    });
    todayBtn.addEventListener('click', () => load({ month: todayMonth() }, { push: true }));

    monthInput.addEventListener('change', () => {
      const nextMonth = monthInput.value || filters.month || todayMonth();
      if (!monthInput.value) monthInput.value = nextMonth;
      load({ month: nextMonth, user_id: String(memberSelect.value || '').trim() }, { push: true });
    });
    memberSelect.addEventListener('change', () => {
      load({ user_id: String(memberSelect.value || '').trim() }, { push: true });
    });

    bindFilterChips(conditionChips, (val) => {
      condition = val || 'all';
      renderAll();
    });
    sortSelect.addEventListener('change', () => {
      sortMode = sortSelect.value || 'name';
      renderAll();
    });
    workdaysToggle.addEventListener('change', () => {
      workdaysOnly = workdaysToggle.checked;
      renderAll();
    });
    viewButtons.forEach((btn) => {
      btn.addEventListener('click', () => {
        userPickedView = true;
        viewMode = btn.getAttribute('data-recap-view') || 'matrix';
        renderAll();
      });
    });

    window.addEventListener('resize', () => {
      if (userPickedView || panel.hidden) return;
      const preferred = window.innerWidth < 720 ? 'cards' : 'matrix';
      if (preferred !== viewMode) {
        viewMode = preferred;
        renderAll();
      }
    });

    panel._loadRecap = (targetUrl) => {
      syncFilterChips(conditionChips, condition);
      if (!userPickedView) {
        viewMode = window.innerWidth < 720 ? 'cards' : 'matrix';
      }
      return load({
        month: targetUrl.searchParams.get('month') || todayMonth(),
        user_id: targetUrl.searchParams.get('user_id') || '',
      }, { forceRefresh: false });
    };
  }

  await panel._loadRecap(url);
}
