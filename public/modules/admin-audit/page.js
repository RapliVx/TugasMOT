import { mountPagination, renderAuditCard } from '../../assets/js/components/ui.js';
import { isStaff } from '../../assets/js/core/access.js';
import { apiRequest, getCachedResponse } from '../../assets/js/core/api.js';
import { renderTemplate } from '../../assets/js/core/templates.js';
import { observeConnectedShapes } from '../../assets/js/shared/connected-shape.js';
import {
  bindFilterChips,
  createFilterStore,
  renderFilterPills,
  setupAdvancedFilterDialog,
  syncFilterChips,
} from '../../assets/js/shared/filters.js';
import { renderPageIntro, renderShell } from '../../assets/js/shared/shell.js';
import { renderEmptyState } from '../../assets/js/shared/task-list.js';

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

function buildAuditUrl(basePath, filters, page = 1) {
  const params = new URLSearchParams();
  if (filters.type && filters.type !== 'all') params.set('type', filters.type);
  if (filters.date_from) params.set('date_from', filters.date_from);
  if (filters.date_to) params.set('date_to', filters.date_to);
  if (page > 1) params.set('page', String(page));
  const qs = params.toString();
  return `${basePath}${qs ? `?${qs}` : ''}`;
}

export async function renderAdminAuditPage(panel, url) {
  const isSelfAudit = url.pathname === '/audit';
  const basePath = isSelfAudit ? '/audit' : '/admin/audit';
  const apiPath = isSelfAudit ? '/api/audit' : '/api/admin/audit';
  const pageTitle = isSelfAudit ? 'Riwayat Audit Saya' : 'Riwayat Audit';

  await renderShell({ pageTitle, activeNav: 'audit' });

  if (!panel.dataset.mounted) {
    panel.dataset.mounted = '1';
    const [pageFrag, filterFrag] = await Promise.all([
      renderTemplate('modules/admin-audit/page.html'),
      renderTemplate('components/filter-dialog.html'),
    ]);
    panel.replaceChildren(pageFrag, filterFrag);

    await renderPageIntro(
      panel.querySelector('[data-ref="intro-slot"]'),
      pageTitle,
      isSelfAudit
        ? 'Jejak perubahan tugas dan absensi Anda beserta waktu dan catatannya.'
        : 'Jejak perubahan tugas dan absensi beserta pelaku, waktu, dan catatannya.'
    );

    const chipsEl = panel.querySelector('m-chips[data-audit-chips]');
    const visitChip = panel.querySelector('[data-audit-chip-visit]');
    if (visitChip) visitChip.hidden = !isStaff();
    const openFilterBtn = panel.querySelector('[data-audit-open-filter]');
    const pillsWrap = panel.querySelector('[data-audit-active-filters]');
    const listEl = panel.querySelector('[data-audit-list]');
    const messageEl = panel.querySelector('[data-audit-message]');
    const pagination = await mountPagination(panel.querySelector('[data-ref="pagination-slot"]'), { ariaLabel: 'Halaman riwayat audit' });
    const prevBtn = pagination.prevBtn;
    const nextBtn = pagination.nextBtn;

    const auditStore = createFilterStore({
      basePath,
      schema: {
        type: { default: 'all' },
        date_from: { default: '' },
        date_to: { default: '' },
      },
    });

    let filters = { type: 'all', date_from: '', date_to: '' };
    let state = { page: 1, totalPages: 1, generation: 0 };

    const openFilterDialog = setupAdvancedFilterDialog(panel, {
      fields: { member: false, dateRange: true, month: false },
      headline: 'Filter Lanjutan Audit',
      onApply: async (adv) => {
        await load({ date_from: adv.date_from || '', date_to: adv.date_to || '' }, 1, { push: true });
      },
      onReset: async () => {
        await load({ date_from: '', date_to: '' }, 1, { push: true });
      },
    });

    const syncChips = () => {
      syncFilterChips(chipsEl, filters.type || 'all');
    };

    const syncPills = () => {
      const hasAdvanced = Boolean(filters.date_from || filters.date_to);
      const pills = hasAdvanced
        ? [`Tanggal: ${filters.date_from || 'Awal'} s/d ${filters.date_to || 'Akhir'}`]
        : [];
      renderFilterPills(pillsWrap, pills, {
        resetHref: auditStore.buildUrl({ type: filters.type }),
        resetLabel: 'Reset Lanjutan',
        resetAttr: 'data-reset-advanced',
        onReset: () => load({ ...filters, date_from: '', date_to: '' }, 1, { push: true }),
      });
    };

    const renderList = async (entries) => {
      listEl.replaceChildren();
      if (!entries.length) {
        const hasFilter = filters.type !== 'all' || filters.date_from || filters.date_to;
        await renderEmptyState(listEl, {
          icon: 'history',
          title: hasFilter ? 'Tidak ada riwayat audit yang cocok' : 'Belum ada riwayat audit',
          body: hasFilter
            ? 'Ubah jenis aktivitas atau rentang tanggal untuk melihat catatan audit lainnya.'
            : 'Perubahan pada tugas dan absensi akan tercatat di sini secara otomatis.',
        });
        return;
      }
      const cards = await Promise.all(entries.map((entry) => renderAuditCard(entry)));
      listEl.replaceChildren(...cards);
      observeConnectedShapes(listEl);
    };

    const syncUrl = (page) => {
      const next = buildAuditUrl(basePath, filters, page);
      if (next !== window.location.pathname + window.location.search) {
        window.history.replaceState({}, '', next);
      }
    };

    const load = async (nextFilters, page = 1, { push = false, forceRefresh = false } = {}) => {
      const request = ++state.generation;
      filters = { ...filters, ...nextFilters };
      const endpoint = `${apiPath}${buildAuditUrl(basePath, filters, page).slice(basePath.length)}`;
      if (push) window.history.pushState({}, '', buildAuditUrl(basePath, filters, page));
      else syncUrl(page);
      syncChips();
      syncPills();
      const cached = forceRefresh ? null : getCachedResponse(endpoint);
      if (cached?.data) {
        await applyData(cached.data, request);
        if (cached.isFresh) return;
        apiRequest(endpoint).then((fresh) => { if (request === state.generation && !panel.hidden) return applyData(fresh, request); }).catch(() => {});
        return;
      }
      messageEl.textContent = 'Memuat riwayat audit...';
      messageEl.className = 'alert-banner alert-banner--info';
      try {
        const data = await apiRequest(endpoint);
        if (request !== state.generation || panel.hidden) return;
        await applyData(data, request);
      } catch (error) {
        if (request === state.generation && !panel.hidden) {
          messageEl.textContent = error.message || 'Gagal memuat riwayat audit.';
          messageEl.className = 'alert-banner alert-banner--error';
        }
      }
    };

    const applyData = async (data, request = state.generation) => {
      if (request !== state.generation || panel.hidden) return;
      state.page = data.page || 1;
      const perPage = data.per_page || 20;
      state.totalPages = Math.max(1, Math.ceil((data.total || 0) / perPage));
      messageEl.textContent = data.total > 0
        ? `${Number(data.total).toLocaleString('id-ID')} catatan audit ditemukan.`
        : 'Belum ada catatan audit.';
      messageEl.className = 'alert-banner alert-banner--info';
      await renderList(data.entries || []);
      if (request !== state.generation || panel.hidden) return;
      pagination.update(state.page, state.totalPages, data.total || 0);
    };

    bindFilterChips(chipsEl, (val) => {
      load({ type: val || 'all' }, 1, { push: true });
    });
    openFilterBtn.addEventListener('click', () => {
      openFilterDialog?.(filters);
    });
    prevBtn.addEventListener('click', () => { if (state.page > 1) load({}, state.page - 1, { push: true }); });
    nextBtn.addEventListener('click', () => { if (state.page < state.totalPages) load({}, state.page + 1, { push: true }); });

    panel._loadAudit = (targetUrl) => {
      const requestedPage = Number(targetUrl.searchParams.get('page') || '1');
      const next = {
        type: targetUrl.searchParams.get('type') || 'all',
        date_from: targetUrl.searchParams.get('date_from') || '',
        date_to: targetUrl.searchParams.get('date_to') || '',
      };
      return load(next, Number.isFinite(requestedPage) && requestedPage > 0 ? requestedPage : 1);
    };
  }

  await panel._loadAudit(url);
}
