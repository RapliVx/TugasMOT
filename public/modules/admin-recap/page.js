import { apiRequest } from '../../assets/js/core/api.js';
import { renderTemplate } from '../../assets/js/core/templates.js';
import { renderPageIntro, renderShell } from '../../assets/js/shared/shell.js';

const CODES = {
  hadir: 'H',
  pending: 'P',
  izin: 'I',
  izin_pending: 'IP',
  alpha: 'A',
  libur: '-',
  kosong: '·',
};

function todayMonth() {
  const now = new Date();
  return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}`;
}

export async function renderAdminRecapPage(panel, url) {
  await renderShell({ pageTitle: 'Rekap Absensi', activeNav: 'recap' });

  if (!panel.dataset.mounted) {
    panel.dataset.mounted = '1';
    const frag = await renderTemplate('modules/admin-recap/page.html');
    panel.replaceChildren(frag);

    await renderPageIntro(
      panel.querySelector('[data-ref="intro-slot"]'),
      'Rekap Absensi Bulanan',
      'Matriks kehadiran anggota per tanggal dalam satu bulan, lengkap dengan penanda hari libur dan akhir pekan.'
    );

    const monthInput = panel.querySelector('[data-recap-month]');
    const memberSelect = panel.querySelector('[data-recap-member]');
    const applyBtn = panel.querySelector('[data-recap-apply]');
    const printLink = panel.querySelector('[data-recap-print]');
    const messageEl = panel.querySelector('[data-recap-message]');
    const tableEl = panel.querySelector('[data-recap-table]');
    const hintEl = panel.querySelector('[data-recap-hint]');

    let generation = 0;
    let latestData = null;

    const updateUrl = (month, userId) => {
      const params = new URLSearchParams();
      params.set('month', month);
      if (userId) params.set('user_id', userId);
      window.history.replaceState({}, '', `/admin/recap?${params}`);
    };

    const render = (data) => {
      latestData = data;
      tableEl.replaceChildren();

      const head = document.createElement('thead');
      const headRow = document.createElement('tr');
      const memberTh = document.createElement('th');
      memberTh.className = 'recap-table__member';
      memberTh.scope = 'col';
      memberTh.textContent = 'Anggota';
      headRow.appendChild(memberTh);

      data.days.forEach((day) => {
        const th = document.createElement('th');
        th.scope = 'col';
        th.className = `recap-table__day${day.is_weekend ? ' is-weekend' : ''}${day.is_holiday ? ' is-holiday' : ''}`;
        th.textContent = String(day.day);
        th.title = day.holiday_name ? `${day.date} - ${day.holiday_name}` : (day.is_weekend ? `${day.date} - Akhir pekan` : day.date);
        headRow.appendChild(th);
      });
      ['H', 'I', 'P', 'A'].forEach((label) => {
        const th = document.createElement('th');
        th.scope = 'col';
        th.className = 'recap-table__sum';
        th.textContent = label;
        th.title = label === 'H' ? 'Hadir' : label === 'I' ? 'Izin disetujui' : label === 'P' ? 'Menunggu' : 'Belum absen / ditolak';
        headRow.appendChild(th);
      });
      head.appendChild(headRow);

      const body = document.createElement('tbody');
      if (!data.members.length) {
        const tr = document.createElement('tr');
        const td = document.createElement('td');
        td.colSpan = data.days.length + 5;
        td.className = 'recap-table__empty';
        td.textContent = 'Tidak ada anggota untuk ditampilkan pada bulan ini.';
        tr.appendChild(td);
        body.appendChild(tr);
      }
      data.members.forEach((member) => {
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

        member.cells.forEach((cell, index) => {
          const td = document.createElement('td');
          const day = data.days[index];
          td.className = `recap-cell recap-cell--${cell.code}${day?.is_weekend ? ' is-weekend' : ''}${day?.is_holiday ? ' is-holiday' : ''}`;
          td.textContent = CODES[cell.code] || '?';
          td.title = `${day?.date || ''}: ${cell.label}`;
          tr.appendChild(td);
        });

        const counts = member.counts || {};
        [counts.hadir ?? 0, counts.izin ?? 0, counts.pending ?? 0, counts.alpha ?? 0].forEach((value) => {
          const td = document.createElement('td');
          td.className = 'recap-table__sum';
          td.textContent = String(value);
          tr.appendChild(td);
        });
        body.appendChild(tr);
      });

      tableEl.append(head, body);

      const holidayCount = Object.keys(data.holidays || {}).length;
      hintEl.textContent = `Menampilkan ${data.members.length} anggota pada ${data.label}. ${holidayCount} hari libur tercatat.`
        + (data.skip_off_days ? ' Pengaturan saat ini melewati akhir pekan dan hari libur pada roster/ekspor.' : '');
    };

    const load = async () => {
      const month = monthInput.value || todayMonth();
      const userId = memberSelect.value;
      const request = ++generation;
      updateUrl(month, userId);
      const params = new URLSearchParams({ month });
      if (userId) params.set('user_id', userId);
      const printParams = new URLSearchParams({ month });
      if (userId) printParams.set('user_id', userId);
      printLink.setAttribute('href', `/admin/attendance/recap/print?${printParams}`);
      messageEl.textContent = 'Memuat rekap absensi...';
      try {
        const data = await apiRequest(`/api/admin/attendance/recap?${params}`, { noCache: true, skipDedup: true });
        if (request !== generation || panel.hidden) return;
        const current = memberSelect.value;
        memberSelect.replaceChildren(new Option('Semua anggota', ''));
        (data.members || []).forEach((member) => {
          memberSelect.add(new Option(`${member.name}${member.is_active ? '' : ' (nonaktif)'}`, String(member.id)));
        });
        memberSelect.value = current && [...memberSelect.options].some((o) => o.value === current) ? current : '';
        render(data);
        messageEl.textContent = `Rekap ${data.label} siap. Gunakan tombol Cetak / PDF untuk mencetak atau menyimpan sebagai PDF.`;
      } catch (error) {
        if (request === generation && !panel.hidden) {
          messageEl.textContent = error.message || 'Gagal memuat rekap absensi.';
          messageEl.className = 'alert-banner alert-banner--error';
        }
      }
    };

    applyBtn.addEventListener('click', () => load());
    monthInput.addEventListener('change', () => load());
    memberSelect.addEventListener('change', () => load());
    panel._loadRecap = () => {
      monthInput.value = url.searchParams.get('month') || todayMonth();
      const userId = url.searchParams.get('user_id') || '';
      if (userId) memberSelect.add(new Option(`Anggota #${userId}`, userId));
      memberSelect.value = userId;
      return load();
    };
  }

  if (url.searchParams.get('month')) {
    const monthInput = panel.querySelector('[data-recap-month]');
    if (monthInput) monthInput.value = url.searchParams.get('month');
  }
  await panel._loadRecap();
}
