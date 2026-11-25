import { apiRequest } from '../core/api.js';
import { ref, renderTemplate } from '../core/templates.js';
import { setupDeleteDialog } from '../modules/dialogs.js';
import { renderPageIntro, renderShell } from '../modules/shell.js';
import { renderTaskList } from '../modules/task-list.js';

export async function renderTasksPage(url) {
  await renderShell({
    pageTitle: 'Tugas Saya',
    activeNav: 'tasks',
    hasFab: true,
  });

  const pageSlot = document.getElementById('page-slot');
  const fabSlot = document.getElementById('app-fab-slot');
  const dialogsSlot = document.getElementById('app-dialogs-slot');

  const pageFrag = await renderTemplate('pages/tasks.html');
  pageSlot.replaceChildren(pageFrag);
  await renderPageIntro(
    pageSlot.querySelector('[data-ref="intro-slot"]'),
    'Tugas Saya',
    'Ringkasan laporan yang Anda setor beserta status verifikasi pengurus.'
  );

  const fabFrag = await renderTemplate('components/fab-create.html');
  fabSlot.replaceChildren(fabFrag);

  const deleteDialogFrag = await renderTemplate('components/delete-dialog.html');
  dialogsSlot.replaceChildren(deleteDialogFrag);

  const pageRoot = pageSlot.querySelector('.page-stack');
  const stripEl = pageSlot.querySelector('[data-ref="status-strip"]');
  const chipsEl = pageSlot.querySelector('m-chips[data-filter-chips]');
  const tasksContent = pageSlot.querySelector('[data-tasks-content]');

  const loadData = async (statusParam) => {
    const qs = statusParam && statusParam !== 'all' ? `?status=${encodeURIComponent(statusParam)}` : '';
    tasksContent.classList.add('is-loading');

    try {
      const data = await apiRequest(`/api/tasks${qs}`);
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

      const renderUpdate = () => renderTaskList(tasksContent, data.tasks || [], 'user', emptyConfig);
      if (document.startViewTransition) {
        document.startViewTransition(renderUpdate);
      } else {
        await renderUpdate();
      }
    } finally {
      tasksContent.classList.remove('is-loading');
    }
  };

  const applyFilter = async (href, push = true) => {
    const nextUrl = new URL(href, window.location.origin);
    if (push) {
      window.history.pushState({}, '', nextUrl.pathname + nextUrl.search);
    }
    await loadData(nextUrl.searchParams.get('status'));
  };

  const openDeleteDialog = setupDeleteDialog(dialogsSlot, async () => {
    const currentStatus = new URL(window.location.href).searchParams.get('status');
    await loadData(currentStatus);
  });

  chipsEl.addEventListener('change', (event) => {
    const raw = event.detail?.value ?? chipsEl.value;
    const val = Array.isArray(raw) ? raw[0] : raw;
    const chip = chipsEl.querySelector(`m-chip[value="${CSS.escape(String(val || 'all'))}"]`);
    const href = chip?.getAttribute('data-href');
    if (href) applyFilter(href);
  });

  pageRoot.addEventListener('click', (event) => {
    const chip = event.target.closest('m-chip[data-href]');
    if (chip) {
      event.preventDefault();
      applyFilter(chip.getAttribute('data-href'));
      return;
    }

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

  await loadData(url.searchParams.get('status'));
}
