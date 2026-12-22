import { apiRequest, getCachedResponse } from '../../assets/js/core/api.js';
import { ref, renderTemplate } from '../../assets/js/core/templates.js';
import { setupDeleteDialog } from '../../assets/js/shared/dialogs.js';
import { renderPageIntro, renderShell } from '../../assets/js/shared/shell.js';
import { renderTaskList } from '../../assets/js/shared/task-list.js';

export async function renderTasksPage(panel, url) {
  await renderShell({ pageTitle: 'Tugas Saya', activeNav: 'tasks', hasFab: true });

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
      'Tugas Saya',
      'Ringkasan laporan yang Anda setor beserta status verifikasi pengurus.'
    );

    const stripEl = panel.querySelector('[data-ref="status-strip"]');
    const chipsEl = panel.querySelector('m-chips[data-filter-chips]');
    const tasksContent = panel.querySelector('[data-tasks-content]');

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

      chipsEl.value = activeStatus;
      chipsEl.setAttribute('value', activeStatus);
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
        const selected = val === activeStatus;
        if ('selected' in chip) chip.selected = selected;
        chip.toggleAttribute('selected', selected);
      });

      const emptyConfig = (summary.all ?? 0) === 0
        ? {
            icon: 'assignment',
            title: 'Belum ada tugas yang disetor',
            body: 'Mulai catat pekerjaan yang sudah selesai beserta lampiran buktinya agar dapat diperiksa pengurus.',
            actionHref: '/tasks/create',
            actionLabel: 'Setor Tugas Pertama',
            actionVariant: 'filled',
          }
        : {
            icon: 'assignment',
            title: 'Tidak ada tugas pada status ini',
            body: 'Belum ada laporan tugas dengan status yang sedang dipilih.',
            actionHref: '/tasks',
            actionLabel: 'Tampilkan Semua Tugas',
            actionVariant: 'outlined',
          };

      await renderTaskList(tasksContent, data.tasks || [], 'user', emptyConfig);
    };

    const loadData = async (statusParam, { forceRefresh = false } = {}) => {
      const qs = statusParam && statusParam !== 'all' ? `?status=${encodeURIComponent(statusParam)}` : '';
      const endpoint = `/api/tasks${qs}`;
      let cached = forceRefresh ? null : getCachedResponse(endpoint);

      if (!cached && !forceRefresh && statusParam && statusParam !== 'all') {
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
          panel._lastDataRef = fresh;
          return applyData(fresh);
        }).catch(() => {});
        return;
      }

      try {
        const data = await apiRequest(endpoint);
        panel._lastDataRef = data;
        await applyData(data);
      } catch {
        // Handled by apiRequest.
      }
    };

    const applyFilter = async (href, push = true) => {
      const nextUrl = new URL(href, window.location.origin);
      const nextTarget = nextUrl.pathname + nextUrl.search;
      const currentTarget = window.location.pathname + window.location.search;
      if (push) {
        if (nextTarget === currentTarget) return;
        window.history.pushState({}, '', nextTarget);
      }
      await loadData(nextUrl.searchParams.get('status'));
    };

    const openDeleteDialog = setupDeleteDialog(panel, async () => {
      const currentStatus = new URL(window.location.href).searchParams.get('status');
      await loadData(currentStatus, { forceRefresh: true });
    });

    chipsEl.addEventListener('change', (event) => {
      const raw = event.detail?.value ?? chipsEl.value;
      const val = Array.isArray(raw) ? raw[0] : raw;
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
        applyFilter('/tasks');
        return;
      }

      const delBtn = event.target.closest('[data-open-delete]');
      if (delBtn && openDeleteDialog) {
        openDeleteDialog(delBtn);
      }
    });

    panel._refreshTasks = (statusParam) => loadData(statusParam);
  }

  await panel._refreshTasks(url.searchParams.get('status'));
}
