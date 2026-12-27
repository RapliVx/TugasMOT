import { isTeacher } from '../../assets/js/core/access.js';
import { apiRequest, getCachedResponse } from '../../assets/js/core/api.js';
import { ref, renderTemplate } from '../../assets/js/core/templates.js';
import { todayJakarta } from '../../assets/js/shared/attendance.js';
import { observeConnectedShapes } from '../../assets/js/shared/connected-shape.js';
import { setupDeleteDialog, setupVerifyDialog } from '../../assets/js/shared/dialogs.js';
import {
  bindDebouncedSearch,
  bindFilterChips,
  createFilterStore,
  renderFilterPills,
  setupAdvancedFilterDialog,
  syncFilterChips,
} from '../../assets/js/shared/filters.js';
import { renderPageIntro, renderShell } from '../../assets/js/shared/shell.js';
import { renderTaskList } from '../../assets/js/shared/task-list.js';

const STATUS_LABELS = {
  pending: 'Menunggu',
  approved: 'Disetujui',
  revision: 'Perlu Revisi',
  rejected: 'Ditolak',
  deleted: 'Dihapus',
};

function statusLabel(value) {
  return STATUS_LABELS[value] || value || '';
}

function todayLocalYmd() {
  return todayJakarta();
}

const monitorStore = createFilterStore({
  basePath: '/admin/monitor',
  schema: {
    status: { default: '' },
    user_id: { default: '' },
    date_from: { default: '' },
    date_to: { default: '' },
    search: { default: '' },
  },
});

function buildMonitorUrl(filters) {
  return monitorStore.buildUrl(filters);
}

export async function renderAdminMonitorPage(panel, url) {
  const teacher = isTeacher();
  await renderShell({
    pageTitle: teacher ? 'Pantau Kegiatan Siswa' : 'Verifikasi Kegiatan Siswa',
    activeNav: 'monitor',
    exportQuery: url.search.replace(/^\?/, ''),
  });

  if (!panel.dataset.mounted) {
    panel.dataset.mounted = '1';

    const [pageFrag, filterFrag, verifyFrag, deleteFrag, historyFrag] = await Promise.all([
      renderTemplate('modules/admin-monitor/page.html'),
      renderTemplate('components/filter-dialog.html'),
      renderTemplate('components/verify-dialog.html'),
      renderTemplate('components/delete-dialog.html'),
      renderTemplate('components/history-dialog.html'),
    ]);
    panel.replaceChildren(pageFrag, filterFrag, verifyFrag, deleteFrag, historyFrag);

    await renderPageIntro(
      panel.querySelector('[data-ref="intro-slot"]'),
      teacher ? 'Pantau Kegiatan Siswa' : 'Verifikasi Kegiatan Siswa',
      teacher
        ? 'Pantau jurnal kegiatan dan lampiran bukti siswa bimbingan Anda. Untuk menulis catatan, buka Catatan Harian.'
        : 'Periksa laporan kegiatan siswa PKL, tinjau lampiran bukti, dan tetapkan status verifikasi.'
    );

    const kpiGridEl = panel.querySelector('[data-ref="kpi-grid"]');
    const chipsEl = panel.querySelector('m-chips[data-filter-chips]');
    const filterBtn = panel.querySelector('#open-filter-dialog');
    const exportLink = panel.querySelector('[data-ref="export-link"]');
    const pillsWrap = panel.querySelector('[data-ref="active-filter-pills"]');
    const tasksContent = panel.querySelector('[data-tasks-content]');
    const loadingBar = panel.querySelector('[data-ref="loading-bar"]');
    const searchInput = panel.querySelector('[data-monitor-search]');
    const historyDialog = panel.querySelector('#history-dialog');
    const historyContent = panel.querySelector('#history-content');
    let historyGeneration = 0;

    const openHistory = async (taskId, title) => {
      const generation = ++historyGeneration;
      historyDialog.setAttribute('headline', title ? `Riwayat: ${title}` : 'Riwayat Perubahan Tugas');
      historyContent.replaceChildren();
      const loading = document.createElement('p');
      loading.textContent = 'Memuat riwayat...';
      historyContent.appendChild(loading);
      historyDialog.show();
      try {
        const data = await apiRequest(`/api/admin/monitor/${taskId}/history`, { noCache: true, skipDedup: true });
        if (generation !== historyGeneration) return;
        historyContent.replaceChildren();
        const items = data.history || [];
        if (!items.length) {
          const empty = document.createElement('p');
          empty.textContent = 'Belum ada riwayat perubahan.';
          historyContent.appendChild(empty);
          return;
        }
        items.forEach((log) => {
          const item = document.createElement('section');
          item.className = 'attendance-history-entry';
          const titleEl = document.createElement('h3');
          titleEl.textContent = `${log.action_label} oleh ${log.actor_name}`;
          const timeEl = document.createElement('p');
          timeEl.textContent = log.created_at_label || '';
          item.append(titleEl, timeEl);
          if (log.old_status && log.new_status && log.old_status !== log.new_status) {
            const statusEl = document.createElement('p');
            statusEl.className = 'attendance-text';
            statusEl.textContent = `Status: ${statusLabel(log.old_status)} -> ${statusLabel(log.new_status)}`;
            item.appendChild(statusEl);
          }
          if (log.note) {
            const noteEl = document.createElement('p');
            noteEl.className = 'attendance-text';
            noteEl.textContent = `Catatan: ${log.note}`;
            item.appendChild(noteEl);
          }
          historyContent.appendChild(item);
        });
      } catch (error) {
        if (generation === historyGeneration) {
          historyContent.replaceChildren(Object.assign(document.createElement('p'), { textContent: error.message || 'Gagal memuat riwayat.' }));
        }
      }
    };
    historyDialog.querySelectorAll('[data-close-dialog]').forEach((btn) => btn.addEventListener('click', () => historyDialog.close?.()));
    historyDialog.addEventListener('cancel', () => { historyGeneration++; });

    let currentFilters = { status: null, user_id: null, date_from: null, date_to: null, search: null };
    let latestMembers = [];
    const searchControl = bindDebouncedSearch(searchInput, (val) => {
      loadData({ ...currentFilters, search: val || null }, { push: false });
    });
    const openFilterDialog = setupAdvancedFilterDialog(panel, {
      fields: { member: true, dateRange: true, month: false },
      onApply: async (adv) => {
        await loadData({ ...currentFilters, ...adv }, { push: true });
      },
      onReset: async () => {
        searchControl.setValue('', { force: true });
        await loadData({ status: currentFilters.status, user_id: null, date_from: null, date_to: null, search: null }, { push: true });
      },
    });

    const applyData = async (data) => {
      const kpi = data.kpi || { pending: 0, today: 0, approved: 0, revision: 0 };
      currentFilters = data.filters || currentFilters;
      latestMembers = data.members || latestMembers;
      const exportQs = data.exportQuery ? `?${data.exportQuery}` : '';
      exportLink.setAttribute('href', `/admin/export${exportQs}`);
      document.querySelectorAll('m-navigation-bar-item[value="export"], .side-nav-item[data-nav-value="export"]')
        .forEach((el) => el.setAttribute('data-nav-href', `/admin/export${exportQs}`));

      const normalizedUrl = buildMonitorUrl(currentFilters);
      if (normalizedUrl !== window.location.pathname + window.location.search) {
        window.history.replaceState({}, '', normalizedUrl);
      }
      searchControl.setValue(currentFilters.search || '');

      const todayStr = todayLocalYmd();
      const kpiConfig = [
        { label: 'Antrean Pending', icon: 'schedule', value: kpi.pending ?? 0, modifier: 'highlight', href: buildMonitorUrl({ status: 'pending', user_id: null, date_from: null, date_to: null }) },
        { label: 'Hari Ini', icon: 'today', value: kpi.today ?? 0, modifier: '', href: buildMonitorUrl({ status: null, user_id: null, date_from: todayStr, date_to: todayStr }) },
        { label: 'Disetujui', icon: 'check_circle', value: kpi.approved ?? 0, modifier: 'approved', href: buildMonitorUrl({ status: 'approved', user_id: null, date_from: null, date_to: null }) },
        { label: 'Revisi', icon: 'edit_note', value: kpi.revision ?? 0, modifier: (kpi.revision ?? 0) > 0 ? 'revision' : '', href: buildMonitorUrl({ status: 'revision', user_id: null, date_from: null, date_to: null }) },
      ];

      const kpiFrags = await Promise.all(kpiConfig.map((card) => renderTemplate('components/kpi-card.html', (f) => {
        const cardEl = ref(f, 'card');
        cardEl.setAttribute('href', card.href);
        cardEl.setAttribute('data-kpi-filter', '');
        if (card.modifier) cardEl.classList.add(`kpi-card--${card.modifier}`);
        ref(f, 'label').textContent = card.label;
        ref(f, 'icon').textContent = card.icon;
        ref(f, 'value').textContent = String(card.value);
      })));
      kpiGridEl.replaceChildren(...kpiFrags);
      observeConnectedShapes(kpiGridEl);

      const statusVal = currentFilters.status || 'all';
      syncFilterChips(chipsEl, statusVal);
      chipsEl.querySelectorAll('m-chip').forEach((chip) => {
        const val = chip.getAttribute('value');
        const chipStatus = val === 'all' ? null : val;
        chip.setAttribute('data-href', buildMonitorUrl({ ...currentFilters, status: chipStatus }));
      });

      const advCount = Number(data.advancedCount || 0);
      filterBtn.textContent = advCount > 0 ? `Filter Lanjutan (${advCount})` : 'Filter Lanjutan';

      const pills = [];
      if (data.selectedMemberName) pills.push(`Siswa: ${data.selectedMemberName}`);
      if (currentFilters.date_from || currentFilters.date_to) {
        pills.push(`Tanggal: ${currentFilters.date_from || 'Awal'} s/d ${currentFilters.date_to || 'Akhir'}`);
      }
      if (currentFilters.search) pills.push(`Cari: ${currentFilters.search}`);
      renderFilterPills(pillsWrap, pills, {
        resetHref: buildMonitorUrl({ status: currentFilters.status, user_id: null, date_from: null, date_to: null, search: null }),
        resetLabel: 'Reset Lanjutan',
        resetAttr: 'data-reset-advanced',
        onReset: () => {
          searchControl.setValue('', { force: true });
          loadData({ status: currentFilters.status, user_id: null, date_from: null, date_to: null, search: null }, { push: true });
        },
      });

      const hasAnyFilter = Boolean(currentFilters.status || currentFilters.user_id || currentFilters.date_from || currentFilters.date_to || currentFilters.search);
      const emptyConfig = hasAnyFilter
        ? {
            icon: 'inbox',
            title: 'Tidak ada kegiatan yang cocok dengan filter',
            body: 'Ubah status, siswa, rentang tanggal, atau kata kunci pencarian untuk melihat laporan kegiatan lainnya.',
            actionHref: '/admin/monitor',
            actionLabel: 'Reset Semua Filter',
            actionVariant: 'outlined',
          }
        : {
            icon: 'inbox',
            title: 'Belum ada kegiatan yang disetor siswa',
            body: 'Laporan kegiatan dari siswa akan muncul di sini setelah dikirim.',
          };

      await renderTaskList(tasksContent, data.tasks || [], 'admin', emptyConfig);
    };

    let loadGeneration = 0;
    const loadData = async (filters, { push = false, forceRefresh = false } = {}) => {
      const nextPath = buildMonitorUrl(filters);
      const currentPath = window.location.pathname + window.location.search;
      if (push && nextPath === currentPath) {
        return;
      }
      const generation = ++loadGeneration;
      currentFilters = { ...filters };
      if (push) {
        window.history.pushState({}, '', nextPath);
      }

      const qs = nextPath.includes('?') ? nextPath.slice(nextPath.indexOf('?')) : '';
      const endpoint = `/api/admin/monitor${qs}`;
      let cached = forceRefresh ? null : getCachedResponse(endpoint);

      if (!cached && !forceRefresh && filters.status && !filters.user_id && !filters.date_from && !filters.date_to && !filters.search) {
        const fullCached = getCachedResponse('/api/admin/monitor');
        if (fullCached?.data) {
          cached = {
            isFresh: fullCached.isFresh,
            data: {
              ...fullCached.data,
              filters: { ...filters },
              exportQuery: buildMonitorUrl(filters).split('?')[1] || '',
              tasks: (fullCached.data.tasks || []).filter((t) => t.status === filters.status),
            },
          };
        }
      }

      if (cached) {
        if (panel._lastDataRef !== cached.data) {
          panel._lastDataRef = cached.data;
          await applyData(cached.data);
        }
        if (cached.isFresh) return;
        apiRequest(endpoint).then((fresh) => {
          if (generation !== loadGeneration || panel.hidden) return;
          panel._lastDataRef = fresh;
          return applyData(fresh);
        }).catch(() => {});
        return;
      }

      if (loadingBar) loadingBar.hidden = false;
      try {
        const data = await apiRequest(endpoint);
        if (generation !== loadGeneration || panel.hidden) return;
        panel._lastDataRef = data;
        await applyData(data);
      } catch {
        // Handled by apiRequest.
      } finally {
        if (generation === loadGeneration && loadingBar) loadingBar.hidden = true;
      }
    };

    const openVerifyDialog = setupVerifyDialog(panel, () => loadData(currentFilters, { forceRefresh: true }));
    const openDeleteDialog = setupDeleteDialog(panel, () => loadData(currentFilters, { forceRefresh: true }));

    filterBtn.addEventListener('click', () => {
      openFilterDialog?.(currentFilters, { members: latestMembers });
    });

    bindFilterChips(chipsEl, (val) => {
      const nextStatus = val && val !== 'all' ? val : null;
      loadData({ ...currentFilters, status: nextStatus, search: searchInput.value.trim() || null }, { push: true });
    });

    panel.addEventListener('click', (event) => {
      if (!(event.target instanceof Element)) return;

      const kpiLink = event.target.closest('.kpi-grid a.kpi-card[data-kpi-filter]');
      if (kpiLink) {
        event.preventDefault();
        const kpiUrl = new URL(kpiLink.getAttribute('href'), window.location.origin);
        loadData({
          status: kpiUrl.searchParams.get('status') || null,
          user_id: null,
          date_from: kpiUrl.searchParams.get('date_from') || null,
          date_to: kpiUrl.searchParams.get('date_to') || null,
        }, { push: true });
        return;
      }

      const resetAll = event.target.closest('[data-tasks-content] .empty-state a[href="/admin/monitor"]');
      if (resetAll) {
        event.preventDefault();
        searchControl.setValue('', { force: true });
        loadData({ status: null, user_id: null, date_from: null, date_to: null, search: null }, { push: true });
        return;
      }

      const verifyBtn = event.target.closest('[data-open-verify]');
      if (verifyBtn && openVerifyDialog) {
        openVerifyDialog(verifyBtn);
        return;
      }

      const historyBtn = event.target.closest('[data-open-history]');
      if (historyBtn) {
        openHistory(historyBtn.getAttribute('data-task-id'), historyBtn.getAttribute('data-task-title'));
        return;
      }

      const delBtn = event.target.closest('[data-open-delete]');
      if (delBtn && openDeleteDialog) {
        openDeleteDialog(delBtn);
      }
    });

    panel._refreshMonitor = (nextFilters) => loadData(nextFilters);
    panel._openTaskHistory = openHistory;
  }

  await panel._refreshMonitor({
    status: url.searchParams.get('status') || null,
    user_id: url.searchParams.get('user_id') || null,
    date_from: url.searchParams.get('date_from') || null,
    date_to: url.searchParams.get('date_to') || null,
    search: url.searchParams.get('search') || null,
  });
}
