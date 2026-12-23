import { apiRequest, getCachedResponse } from '../../assets/js/core/api.js';
import { renderTemplate } from '../../assets/js/core/templates.js';
import { initExternalSubmitButtons } from '../../assets/js/shared/dialogs.js';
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
    panel.replaceChildren(await renderTemplate('modules/admin-recap/page.html'));

    await renderPageIntro(
      panel.querySelector('[data-ref="intro-slot"]'),
      'Rekap Absensi Bulanan',
      'Matriks kehadiran anggota per tanggal dalam satu bulan, lengkap dengan penanda hari libur dan akhir pekan.'
    );

    const openFilterBtn = panel.querySelector('[data-recap-open-filter]');
    const printLink = panel.querySelector('[data-recap-print]');
    const pillsWrap = panel.querySelector('[data-recap-active-filters]');
    const messageEl = panel.querySelector('[data-recap-message]');
    const tableEl = panel.querySelector('[data-recap-table]');
    const hintEl = panel.querySelector('[data-recap-hint]');
    const filterDialog = panel.querySelector('[data-recap-filter-dialog]');
    const filterForm = panel.querySelector('[data-recap-filter-form]');
    const monthInput = filterForm.elements.month;
    const memberSelect = panel.querySelector('[data-recap-member-select]');
    const resetBtn = panel.querySelector('[data-recap-filter-reset]');

    filterDialog.querySelectorAll('[data-close-dialog]').forEach((btn) => btn.addEventListener('click', () => filterDialog.close?.()));
    filterDialog.addEventListener('cancel', () => filterDialog.close?.());
    initExternalSubmitButtons(filterDialog);

    let generation = 0;
    let filters = { month: todayMonth(), user_id: '' };
    let selectedMemberName = '';
    let latestMembers = [];

    const renderMemberOptions = (members = []) => {
      const current = filters.user_id || '';
      memberSelect.querySelectorAll('m-select-option:not([value=""])').forEach((option) => option.remove());
      members.forEach((member) => {
        const option = document.createElement('m-select-option');
        option.setAttribute('value', String(member.id));
        option.textContent = `${member.name}${member.is_active ? '' : ' (nonaktif)'}`;
        memberSelect.appendChild(option);
      });
      if (current && !members.some((member) => String(member.id) === current)) {
        const option = document.createElement('m-select-option');
        option.setAttribute('value', current);
        option.textContent = `Anggota #${current}`;
        memberSelect.appendChild(option);
      }
      memberSelect.value = current;
    };

    const syncPills = () => {
      pillsWrap.replaceChildren();
      const hasAdvanced = Boolean(filters.user_id);
      if (hasAdvanced) {
        const pill = document.createElement('span');
        pill.className = 'active-filter-pill';
        pill.textContent = `Anggota: ${selectedMemberName || `#${filters.user_id}`}`;
        const reset = document.createElement('a');
        reset.className = 'btn-link btn-link--text';
        reset.href = `/admin/recap?month=${encodeURIComponent(filters.month)}`;
        reset.setAttribute('data-reset-advanced', '');
        reset.textContent = 'Reset Lanjutan';
        reset.addEventListener('click', (event) => {
          event.preventDefault();
          load({ month: filters.month, user_id: '' }, { push: true });
        });
        pillsWrap.append(pill, reset);
      }
      pillsWrap.hidden = !hasAdvanced;
    };

    const buildUrl = () => {
      const params = new URLSearchParams({ month: filters.month });
      if (filters.user_id) params.set('user_id', filters.user_id);
      return `/admin/recap?${params}`;
    };

    const render = (data) => {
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

    const applyData = (data) => {
      latestMembers = data.members || [];
      renderMemberOptions(latestMembers);
      selectedMemberName = latestMembers.find((member) => String(member.id) === filters.user_id)?.name || '';
      render(data);
      syncPills();
      messageEl.className = 'alert-banner alert-banner--info';
      messageEl.textContent = `Rekap ${data.label} siap. Gunakan tombol Cetak / PDF untuk mencetak atau menyimpan sebagai PDF.`;
    };

    const load = async (nextFilters, { push = false, forceRefresh = false } = {}) => {
      filters = { ...filters, ...nextFilters, month: nextFilters.month || filters.month || todayMonth() };
      const request = ++generation;
      const params = new URLSearchParams({ month: filters.month });
      if (filters.user_id) params.set('user_id', filters.user_id);
      const printParams = new URLSearchParams({ month: filters.month });
      if (filters.user_id) printParams.set('user_id', filters.user_id);
      printLink.setAttribute('href', `/admin/attendance/recap/print?${printParams}`);
      const nextPath = buildUrl();
      if (push) window.history.pushState({}, '', nextPath);
      else if (nextPath !== window.location.pathname + window.location.search) window.history.replaceState({}, '', nextPath);
      const endpoint = `/api/admin/attendance/recap?${params}`;
      const cached = forceRefresh ? null : getCachedResponse(endpoint);
      if (cached?.data) {
        applyData(cached.data);
        if (cached.isFresh) return;
        apiRequest(endpoint).then((fresh) => { if (request === generation) applyData(fresh); }).catch(() => {});
        return;
      }
      messageEl.textContent = 'Memuat rekap absensi...';
      messageEl.className = 'alert-banner alert-banner--info';
      try {
        const data = await apiRequest(endpoint);
        if (request !== generation || panel.hidden) return;
        applyData(data);
      } catch (error) {
        if (request === generation && !panel.hidden) {
          messageEl.textContent = error.message || 'Gagal memuat rekap absensi.';
          messageEl.className = 'alert-banner alert-banner--error';
        }
      }
    };

    openFilterBtn.addEventListener('click', () => {
      monthInput.value = filters.month;
      renderMemberOptions(latestMembers);
      memberSelect.value = filters.user_id || '';
      filterDialog.show();
    });
    filterForm.addEventListener('submit', (event) => {
      event.preventDefault();
      filterDialog.close?.();
      load({
        month: monthInput.value || todayMonth(),
        user_id: String(memberSelect.value || '').trim(),
      }, { push: true });
    });
    resetBtn.addEventListener('click', () => {
      filterDialog.close?.();
      load({ month: filters.month, user_id: '' }, { push: true });
    });

    panel._loadRecap = (targetUrl) => load({
      month: targetUrl.searchParams.get('month') || todayMonth(),
      user_id: targetUrl.searchParams.get('user_id') || '',
    }, { forceRefresh: false });
  }

  await panel._loadRecap(url);
}
