import { isTeacher } from '../../assets/js/core/access.js';
import { apiRequest, getCachedResponse } from '../../assets/js/core/api.js';
import { ref, renderTemplate } from '../../assets/js/core/templates.js';
import { todayJakarta } from '../../assets/js/shared/attendance.js';
import { observeConnectedShapes } from '../../assets/js/shared/connected-shape.js';
import { setupDeleteDialog, setupFilterDialog, setupVerifyDialog } from '../../assets/js/shared/dialogs.js';
import { renderPageIntro, renderShell } from '../../assets/js/shared/shell.js';
import { renderTaskList } from '../../assets/js/shared/task-list.js';

function todayLocalYmd() {
  return todayJakarta();
}

function buildMonitorUrl(filters) {
  const params = new URLSearchParams();
  if (filters.status) params.set('status', filters.status);
  if (filters.user_id) params.set('user_id', String(filters.user_id));
  if (filters.date_from) params.set('date_from', filters.date_from);
  if (filters.date_to) params.set('date_to', filters.date_to);
  if (filters.search) params.set('search', filters.search);
  const qs = params.toString();
  return `/admin/monitor${qs ? `?${qs}` : ''}`;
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
            statusEl.textContent = `Status: ${log.old_status} -> ${log.new_status}`;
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
    let openFilterDialog = null;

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
      chipsEl.value = statusVal;
      chipsEl.setAttribute('value', statusVal);
      chipsEl.querySelectorAll('m-chip').forEach((chip) => {
        const val = chip.getAttribute('value');
        const chipStatus = val === 'all' ? null : val;
        chip.setAttribute('data-href', buildMonitorUrl({ ...currentFilters, status: chipStatus }));
        const selected = val === statusVal;
        if ('selected' in chip) chip.selected = selected;
        chip.toggleAttribute('selected', selected);
      });

      const advCount = Number(data.advancedCount || 0);
      filterBtn.textContent = advCount > 0 ? `Filter Lanjutan (${advCount})` : 'Filter Lanjutan';

      if (!openFilterDialog) {
        openFilterDialog = setupFilterDialog(panel, {
          members: data.members || [],
          filters: currentFilters,
          onApply: async (adv) => {
            await loadData({ ...currentFilters, ...adv }, { push: true });
          },
          onReset: async () => {
            await loadData({ status: currentFilters.status, user_id: null, date_from: null, date_to: null }, { push: true });
          },
        });
      }

      pillsWrap.replaceChildren();
      if (advCount > 0) {
        pillsWrap.hidden = false;
        if (data.selectedMemberName) {
          const pill = document.createElement('span');
          pill.className = 'active-filter-pill';
          pill.textContent = `Siswa: ${data.selectedMemberName}`;
          pillsWrap.appendChild(pill);
        }
        if (currentFilters.date_from || currentFilters.date_to) {
          const pill = document.createElement('span');
          pill.className = 'active-filter-pill';
          pill.textContent = `Tanggal: ${currentFilters.date_from || 'Awal'} s/d ${currentFilters.date_to || 'Akhir'}`;
          pillsWrap.appendChild(pill);
        }
        if (currentFilters.search) {
          const pill = document.createElement('span');
          pill.className = 'active-filter-pill';
          pill.textContent = `Cari: ${currentFilters.search}`;
          pillsWrap.appendChild(pill);
        }
        const resetLink = document.createElement('a');
        resetLink.className = 'btn-link btn-link--text';
        resetLink.setAttribute('href', buildMonitorUrl({ status: currentFilters.status, user_id: null, date_from: null, date_to: null, search: null }));
        resetLink.setAttribute('data-reset-advanced', '');
        resetLink.textContent = 'Reset Lanjutan';
        pillsWrap.appendChild(resetLink);
      } else {
        pillsWrap.hidden = true;
      }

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

    const loadData = async (filters, { push = false, forceRefresh = false } = {}) => {
      const nextPath = buildMonitorUrl(filters);
      const currentPath = window.location.pathname + window.location.search;
      if (push && nextPath === currentPath) {
        return;
      }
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
          panel._lastDataRef = fresh;
          return applyData(fresh);
        }).catch(() => {});
        return;
      }

      if (loadingBar) loadingBar.hidden = false;
      try {
        const data = await apiRequest(endpoint);
        panel._lastDataRef = data;
        await applyData(data);
      } catch {
        // Handled by apiRequest.
      } finally {
        if (loadingBar) loadingBar.hidden = true;
      }
    };

    const openVerifyDialog = setupVerifyDialog(panel, () => loadData(currentFilters, { forceRefresh: true }));
    const openDeleteDialog = setupDeleteDialog(panel, () => loadData(currentFilters, { forceRefresh: true }));

    filterBtn.addEventListener('click', () => {
      openFilterDialog?.(currentFilters, latestMembers);
    });

    chipsEl.addEventListener('change', (event) => {
      const raw = event.detail?.value ?? chipsEl.value;
      const val = Array.isArray(raw) ? raw[0] : raw;
      const nextStatus = val && val !== 'all' ? val : null;
      loadData({ ...currentFilters, status: nextStatus, search: searchInput.value.trim() || null }, { push: true });
    });

    let searchTimer = null;
    searchInput.addEventListener('input', () => {
      window.clearTimeout(searchTimer);
      searchTimer = window.setTimeout(() => {
        loadData({ ...currentFilters, search: searchInput.value.trim() || null }, { push: false });
      }, 300);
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

      const resetAdv = event.target.closest('[data-reset-advanced]');
      if (resetAdv) {
        event.preventDefault();
        loadData({ status: currentFilters.status, user_id: null, date_from: null, date_to: null }, { push: true });
        return;
      }

      const resetAll = event.target.closest('[data-tasks-content] .empty-state a[href="/admin/monitor"]');
      if (resetAll) {
        event.preventDefault();
        loadData({ status: null, user_id: null, date_from: null, date_to: null }, { push: true });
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
