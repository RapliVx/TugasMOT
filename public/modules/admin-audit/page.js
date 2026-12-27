import { apiRequest, getCachedResponse } from '../../assets/js/core/api.js';
import { renderTemplate } from '../../assets/js/core/templates.js';
import { observeConnectedShapes } from '../../assets/js/shared/connected-shape.js';
import { initExternalSubmitButtons } from '../../assets/js/shared/dialogs.js';
import { renderPageIntro, renderShell } from '../../assets/js/shared/shell.js';
import { renderEmptyState } from '../../assets/js/shared/task-list.js';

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
    panel.replaceChildren(await renderTemplate('modules/admin-audit/page.html'));

    await renderPageIntro(
      panel.querySelector('[data-ref="intro-slot"]'),
      pageTitle,
      isSelfAudit
        ? 'Jejak perubahan tugas dan absensi Anda beserta waktu dan catatannya.'
        : 'Jejak perubahan tugas dan absensi beserta pelaku, waktu, dan catatannya.'
    );

    const chipsEl = panel.querySelector('m-chips[data-audit-chips]');
    const openFilterBtn = panel.querySelector('[data-audit-open-filter]');
    const pillsWrap = panel.querySelector('[data-audit-active-filters]');
    const listEl = panel.querySelector('[data-audit-list]');
    const messageEl = panel.querySelector('[data-audit-message]');
    const pageLabel = panel.querySelector('[data-audit-page-label]');
    const prevBtn = panel.querySelector('[data-audit-prev]');
    const nextBtn = panel.querySelector('[data-audit-next]');
    const filterDialog = panel.querySelector('[data-audit-filter-dialog]');
    const filterForm = panel.querySelector('[data-audit-filter-form]');
    const resetBtn = panel.querySelector('[data-audit-filter-reset]');

    filterDialog.querySelectorAll('[data-close-dialog]').forEach((btn) => btn.addEventListener('click', () => filterDialog.close?.()));
    filterDialog.addEventListener('cancel', () => filterDialog.close?.());
    initExternalSubmitButtons(filterDialog);

    let filters = { type: 'all', date_from: '', date_to: '' };
    let state = { page: 1, totalPages: 1, generation: 0 };

    const syncChips = () => {
      const val = filters.type || 'all';
      chipsEl.value = val;
      chipsEl.setAttribute('value', val);
      chipsEl.querySelectorAll('m-chip').forEach((chip) => {
        const selected = chip.getAttribute('value') === val;
        if ('selected' in chip) chip.selected = selected;
        chip.toggleAttribute('selected', selected);
      });
    };

    const syncPills = () => {
      pillsWrap.replaceChildren();
      const hasAdvanced = Boolean(filters.date_from || filters.date_to);
      const label = filters.date_from || filters.date_to
        ? `Tanggal: ${filters.date_from || 'Awal'} s/d ${filters.date_to || 'Akhir'}`
        : '';
      if (hasAdvanced) {
        const pill = document.createElement('span');
        pill.className = 'active-filter-pill';
        pill.textContent = label;
        const reset = document.createElement('a');
        reset.className = 'btn-link btn-link--text';
        reset.href = buildAuditUrl(basePath, { type: filters.type });
        reset.setAttribute('data-reset-advanced', '');
        reset.textContent = 'Reset Lanjutan';
        reset.addEventListener('click', (event) => {
          event.preventDefault();
          load({ ...filters, date_from: '', date_to: '' }, 1, { push: true });
        });
        pillsWrap.append(pill, reset);
      }
      pillsWrap.hidden = !hasAdvanced;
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
      entries.forEach((entry) => {
        const card = document.createElement('article');
        card.className = `audit-card audit-card--${entry.kind}`;
        const head = document.createElement('div');
        head.className = 'audit-card__head';
        const badge = document.createElement('span');
        badge.className = `audit-badge audit-badge--${entry.kind}`;
        badge.textContent = entry.kind === 'task' ? 'Tugas' : 'Absensi';
        const action = document.createElement('span');
        action.className = `audit-action audit-action--${entry.action}`;
        action.textContent = entry.action_label || entry.action;
        const time = document.createElement('span');
        time.className = 'audit-card__time';
        time.textContent = entry.created_at_label || '';
        head.append(badge, action, time);

        const title = document.createElement('h3');
        title.className = 'audit-card__title';
        title.textContent = `${entry.reference} - ${entry.subject}`;

        const meta = document.createElement('p');
        meta.className = 'field-hint';
        const statusPart = entry.new_status
          ? ` | Status: ${entry.old_status && entry.old_status !== entry.new_status ? `${entry.old_status} -> ` : ''}${entry.new_status}`
          : '';
        meta.textContent = `Oleh ${entry.actor_name || 'Sistem'}${entry.owner_name ? ` | Pemilik: ${entry.owner_name}` : ''}${statusPart}`;

        card.append(head, title, meta);
        if (entry.note) {
          const note = document.createElement('p');
          note.className = 'audit-card__note';
          note.textContent = entry.note;
          card.appendChild(note);
        }
        listEl.appendChild(card);
      });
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
        applyData(cached.data);
        if (cached.isFresh) return;
        apiRequest(endpoint).then((fresh) => { if (request === state.generation) applyData(fresh); }).catch(() => {});
        return;
      }
      messageEl.textContent = 'Memuat riwayat audit...';
      messageEl.className = 'alert-banner alert-banner--info';
      try {
        const data = await apiRequest(endpoint);
        if (request !== state.generation || panel.hidden) return;
        applyData(data);
      } catch (error) {
        if (request === state.generation && !panel.hidden) {
          messageEl.textContent = error.message || 'Gagal memuat riwayat audit.';
          messageEl.className = 'alert-banner alert-banner--error';
        }
      }
    };

    const applyData = async (data) => {
      state.page = data.page || 1;
      const perPage = data.per_page || 20;
      state.totalPages = Math.max(1, Math.ceil((data.total || 0) / perPage));
      messageEl.textContent = data.total > 0
        ? `${Number(data.total).toLocaleString('id-ID')} catatan audit ditemukan.`
        : 'Belum ada catatan audit.';
      messageEl.className = 'alert-banner alert-banner--info';
      await renderList(data.entries || []);
      pageLabel.textContent = `Halaman ${state.page} dari ${state.totalPages} (${data.total || 0} catatan)`;
      prevBtn.disabled = state.page <= 1;
      nextBtn.disabled = state.page >= state.totalPages;
    };

    const openFilterDialog = () => {
      filterForm.elements.date_from.value = filters.date_from || '';
      filterForm.elements.date_to.value = filters.date_to || '';
      filterDialog.show();
    };

    chipsEl.addEventListener('change', (event) => {
      const raw = event.detail?.value ?? chipsEl.value;
      const val = Array.isArray(raw) ? raw[0] : raw;
      load({ type: val || 'all' }, 1, { push: true });
    });
    openFilterBtn.addEventListener('click', openFilterDialog);
    filterForm.addEventListener('submit', (event) => {
      event.preventDefault();
      filterDialog.close?.();
      load({
        date_from: filterForm.elements.date_from.value.trim(),
        date_to: filterForm.elements.date_to.value.trim(),
      }, 1, { push: true });
    });
    resetBtn.addEventListener('click', () => {
      filterDialog.close?.();
      load({ date_from: '', date_to: '' }, 1, { push: true });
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
