import { apiRequest, getCachedResponse } from '../../assets/js/core/api.js';
import { ref, renderTemplate } from '../../assets/js/core/templates.js';
import { setupDeleteDialog } from '../../assets/js/shared/dialogs.js';
import { bindDebouncedSearch, bindFilterChips, createFilterStore, syncFilterChips } from '../../assets/js/shared/filters.js';
import { renderPageIntro, renderShell } from '../../assets/js/shared/shell.js';
import { renderTaskList } from '../../assets/js/shared/task-list.js';

export async function renderTasksPage(panel, url) {
  await renderShell({ pageTitle: 'Jurnal Kegiatan', activeNav: 'tasks', hasFab: true });

  if (!panel.dataset.mounted) {
    panel.dataset.mounted = '1';

    const [pageFrag, fabFrag, deleteDialogFrag] = await Promise.all([
      renderTemplate('modules/tasks/page.html'),
      renderTemplate('components/fab-create.html'),
      renderTemplate('components/delete-dialog.html'),
    ]);

    panel.replaceChildren(pageFrag, fabFrag, deleteDialogFrag);

    await renderPageIntro(
      panel.querySelector('[data-ref="intro-slot"]'),
      'Jurnal Kegiatan',
      'Ringkasan kegiatan PKL yang Anda catat beserta status verifikasi pembimbing PKL.'
    );

    const stripEl = panel.querySelector('[data-ref="status-strip"]');
    const chipsEl = panel.querySelector('m-chips[data-filter-chips]');
    const tasksContent = panel.querySelector('[data-tasks-content]');
    const loadingBar = panel.querySelector('[data-ref="loading-bar"]');
    const searchInput = panel.querySelector('[data-task-search]');
    const todayStripEl = panel.querySelector('[data-ref="today-strip"]');

    const renderTodayShortcut = async () => {
      if (!todayStripEl) return;
      try {
        const data = await apiRequest('/api/attendance', { noCache: true, skipDedup: true });
        const today = data.today;
        const status = today?.status || '';
        const isLeave = today?.type === 'leave';
        const modifier = status === 'approved'
          ? ' today-shortcut--approved'
          : status === 'rejected'
            ? ' today-shortcut--rejected'
            : status === 'pending'
              ? ' today-shortcut--pending'
              : '';
        const card = document.createElement('a');
        card.className = `today-shortcut${modifier}`;
        card.setAttribute('href', '/attendance');
        card.setAttribute('data-link', '');
        const icon = document.createElement('span');
        icon.className = 'material-symbols-outlined';
        icon.setAttribute('aria-hidden', 'true');
        icon.textContent = status === 'approved'
          ? 'check_circle'
          : status === 'rejected'
            ? 'cancel'
            : status === 'pending'
              ? 'schedule'
              : 'event_available';
        const text = document.createElement('span');
        text.className = 'today-shortcut__text';
        const title = document.createElement('span');
        title.className = 'today-shortcut__title';
        title.textContent = status === 'approved'
          ? (isLeave ? 'Izin hari ini disetujui' : 'Kehadiran hari ini terkonfirmasi')
          : status === 'rejected'
            ? 'Pengajuan izin hari ini ditolak'
            : status === 'pending'
              ? (isLeave ? 'Pengajuan izin menunggu persetujuan' : 'Absensi hari ini menunggu konfirmasi')
              : 'Belum absen hari ini';
        const hint = document.createElement('span');
        hint.className = 'today-shortcut__hint';
        hint.textContent = data.server_date ? `Tanggal ${data.server_date} WIB. Ketuk untuk membuka Absensi.` : 'Ketuk untuk membuka Absensi.';
        text.append(title, hint);
        const arrow = document.createElement('span');
        arrow.className = 'material-symbols-outlined today-shortcut__arrow';
        arrow.setAttribute('aria-hidden', 'true');
        arrow.textContent = 'chevron_right';
        card.append(icon, text, arrow);
        todayStripEl.replaceChildren(card);
      } catch {
        todayStripEl.replaceChildren();
      }
    };

    const taskStore = createFilterStore({
      basePath: '/tasks',
      schema: {
        status: { default: '' },
        search: { default: '' },
      },
    });

    const applyData = async (data) => {
      const summary = data.summary || { all: 0, pending: 0, approved: 0, revision: 0 };
      const activeStatus = data.activeStatus || 'all';

      const tilesConfig = [
        { href: '/tasks?status=pending', value: summary.pending ?? 0, label: 'Pending', modifier: 'pending' },
        { href: '/tasks?status=approved', value: summary.approved ?? 0, label: 'Disetujui', modifier: 'approved' },
        { href: '/tasks?status=revision', value: summary.revision ?? 0, label: 'Perlu Revisi', modifier: (summary.revision ?? 0) > 0 ? 'attention' : '' },
      ];

      const tileFrags = await Promise.all(tilesConfig.map((tile) => renderTemplate('components/status-tile.html', (f) => {
        const el = ref(f, 'tile');
        el.setAttribute('href', tile.href);
        if (tile.modifier) el.classList.add(`status-tile--${tile.modifier}`);
        ref(f, 'value').textContent = String(tile.value);
        ref(f, 'label').textContent = tile.label;
      })));
      stripEl.replaceChildren(...tileFrags);

      const chipLabels = {
        all: `Semua (${summary.all ?? 0})`,
        pending: `Pending (${summary.pending ?? 0})`,
        approved: `Disetujui (${summary.approved ?? 0})`,
        revision: `Revisi (${summary.revision ?? 0})`,
      };
      chipsEl.querySelectorAll('m-chip').forEach((chip) => {
        const val = chip.getAttribute('value');
        if (val && chipLabels[val]) {
          chip.textContent = chipLabels[val];
        }
      });
      syncFilterChips(chipsEl, activeStatus);

      const emptyConfig = (summary.all ?? 0) === 0
        ? {
            icon: 'assignment',
            title: 'Belum ada kegiatan yang dicatat',
            body: 'Mulai catat pekerjaan yang sudah selesai beserta lampiran buktinya agar dapat diperiksa pembimbing PKL.',
            actionHref: '/tasks/create',
            actionLabel: 'Catat Kegiatan Pertama',
            actionVariant: 'filled',
          }
        : {
            icon: 'assignment',
            title: 'Tidak ada kegiatan pada status ini',
            body: 'Belum ada catatan kegiatan dengan status atau pencarian yang sedang dipilih.',
            actionHref: '/tasks',
            actionLabel: 'Tampilkan Semua Kegiatan',
            actionVariant: 'outlined',
          };

      await renderTaskList(tasksContent, data.tasks || [], 'user', emptyConfig);
    };

    let loadGeneration = 0;
    const loadData = async (statusParam, searchParam = '', { forceRefresh = false } = {}) => {
      const generation = ++loadGeneration;
      const params = new URLSearchParams();
      if (statusParam && statusParam !== 'all') params.set('status', statusParam);
      const search = String(searchParam || '').trim();
      if (search) params.set('search', search);
      const qs = params.size ? `?${params}` : '';
      const endpoint = `/api/tasks${qs}`;
      let cached = search || forceRefresh ? null : getCachedResponse(endpoint);

      if (!cached && !forceRefresh && !search && statusParam && statusParam !== 'all') {
        const fullCached = getCachedResponse('/api/tasks');
        if (fullCached?.data) {
          cached = {
            isFresh: fullCached.isFresh,
            data: {
              ...fullCached.data,
              activeStatus: statusParam,
              tasks: (fullCached.data.tasks || []).filter((t) => t.status === statusParam),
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

    const currentSearch = () => new URL(window.location.href).searchParams.get('search') || '';

    const searchControl = bindDebouncedSearch(searchInput, (val) => {
      const status = new URL(window.location.href).searchParams.get('status') || '';
      taskStore.syncUrl({ status, search: val }, { push: false });
      loadData(status, val);
    });

    const applyFilter = async (href, { push = true, resetSearch = false } = {}) => {
      const nextUrl = new URL(href, window.location.origin);
      if (resetSearch) {
        searchControl.setValue('', { force: true });
      } else if (!nextUrl.searchParams.has('search') && searchInput.value.trim()) {
        nextUrl.searchParams.set('search', searchInput.value.trim());
      }
      const nextValues = taskStore.readFromUrl(nextUrl);
      if (push) {
        const changed = taskStore.syncUrl(nextValues, { push: true });
        if (!changed && !resetSearch) return;
      }
      await loadData(nextValues.status || null, nextValues.search || '');
    };

    const openDeleteDialog = setupDeleteDialog(panel, async () => {
      const currentStatus = new URL(window.location.href).searchParams.get('status');
      await loadData(currentStatus, currentSearch(), { forceRefresh: true });
    });

    const historyDialog = panel.querySelector('#task-history-dialog');
    const historyContent = panel.querySelector('#task-history-content');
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
        const data = await apiRequest(`/api/tasks/${taskId}/history`, { noCache: true, skipDedup: true });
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
          const h3 = document.createElement('h3');
          h3.textContent = `${log.action_label} oleh ${log.actor_name}`;
          const time = document.createElement('p');
          time.textContent = log.created_at_label || '';
          item.append(h3, time);
          if (log.note) {
            const note = document.createElement('p');
            note.className = 'attendance-text';
            note.textContent = `Catatan: ${log.note}`;
            item.appendChild(note);
          }
          historyContent.appendChild(item);
        });
      } catch (error) {
        if (generation === historyGeneration) {
          const text = document.createElement('p');
          text.textContent = error.message || 'Gagal memuat riwayat.';
          historyContent.replaceChildren(text);
        }
      }
    };
    historyDialog.querySelectorAll('[data-close-dialog]').forEach((btn) => btn.addEventListener('click', () => historyDialog.close?.()));
    historyDialog.addEventListener('cancel', () => { historyGeneration++; });

    bindFilterChips(chipsEl, (val) => {
      const chip = chipsEl.querySelector(`m-chip[value="${CSS.escape(String(val || 'all'))}"]`);
      const href = chip?.getAttribute('data-href');
      if (href) applyFilter(href);
    });

    panel.addEventListener('click', (event) => {
      if (!(event.target instanceof Element)) return;

      const tile = event.target.closest('.status-strip a[href]');
      if (tile) {
        event.preventDefault();
        applyFilter(tile.getAttribute('href'));
        return;
      }

      const emptyReset = event.target.closest('[data-tasks-content] .empty-state a[href="/tasks"]');
      if (emptyReset) {
        event.preventDefault();
        applyFilter('/tasks', { push: true, resetSearch: true });
        return;
      }

      const historyBtn = event.target.closest('[data-open-user-history]');
      if (historyBtn) {
        openHistory(historyBtn.getAttribute('data-task-id'), historyBtn.getAttribute('data-task-title'));
        return;
      }

      const delBtn = event.target.closest('[data-open-delete]');
      if (delBtn && openDeleteDialog) {
        openDeleteDialog(delBtn);
      }
    });

    panel._refreshTasks = (statusParam, searchParam = '') => loadData(statusParam, searchParam);
    panel._refreshTodayShortcut = renderTodayShortcut;
  }

  const searchInput = panel.querySelector('[data-task-search]');
  if (searchInput) searchInput.value = url.searchParams.get('search') || '';
  await panel._refreshTasks(url.searchParams.get('status'), url.searchParams.get('search') || '');
  panel._refreshTodayShortcut?.();
}
