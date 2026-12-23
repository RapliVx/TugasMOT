import { apiRequest } from '../../assets/js/core/api.js';
import { renderTemplate } from '../../assets/js/core/templates.js';
import { observeConnectedShapes } from '../../assets/js/shared/connected-shape.js';
import { renderPageIntro, renderShell } from '../../assets/js/shared/shell.js';

export async function renderAdminAuditPage(panel, url) {
  await renderShell({ pageTitle: 'Riwayat Audit', activeNav: 'audit' });

  if (!panel.dataset.mounted) {
    panel.dataset.mounted = '1';
    const frag = await renderTemplate('modules/admin-audit/page.html');
    panel.replaceChildren(frag);

    await renderPageIntro(
      panel.querySelector('[data-ref="intro-slot"]'),
      'Riwayat Audit',
      'Jejak perubahan tugas dan absensi beserta pelaku, waktu, dan catatannya.'
    );

    const typeSelect = panel.querySelector('[data-audit-type]');
    const fromInput = panel.querySelector('[data-audit-from]');
    const toInput = panel.querySelector('[data-audit-to]');
    const listEl = panel.querySelector('[data-audit-list]');
    const messageEl = panel.querySelector('[data-audit-message]');
    const pageLabel = panel.querySelector('[data-audit-page-label]');
    const prevBtn = panel.querySelector('[data-audit-prev]');
    const nextBtn = panel.querySelector('[data-audit-next]');

    let state = { page: 1, totalPages: 1, generation: 0, busy: false };

    const readFilters = () => ({
      type: typeSelect.value || 'all',
      date_from: fromInput.value || '',
      date_to: toInput.value || '',
    });

    const syncUrl = (page) => {
      const filters = readFilters();
      const params = new URLSearchParams();
      if (filters.type !== 'all') params.set('type', filters.type);
      if (filters.date_from) params.set('date_from', filters.date_from);
      if (filters.date_to) params.set('date_to', filters.date_to);
      if (page > 1) params.set('page', String(page));
      const qs = params.toString();
      window.history.replaceState({}, '', `/admin/audit${qs ? `?${qs}` : ''}`);
    };

    const renderList = (entries) => {
      listEl.replaceChildren();
      if (!entries.length) {
        const empty = document.createElement('p');
        empty.className = 'empty-state';
        empty.textContent = 'Belum ada riwayat audit yang cocok dengan filter.';
        listEl.appendChild(empty);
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
        if (entry.href) {
          // Audit entries are informational; no navigation is required.
        }
        listEl.appendChild(card);
      });
      observeConnectedShapes(listEl);
    };

    const load = async (page = state.page) => {
      const request = ++state.generation;
      const filters = readFilters();
      const params = new URLSearchParams();
      if (filters.type !== 'all') params.set('type', filters.type);
      if (filters.date_from) params.set('date_from', filters.date_from);
      if (filters.date_to) params.set('date_to', filters.date_to);
      if (page > 1) params.set('page', String(page));
      syncUrl(page);
      messageEl.textContent = 'Memuat riwayat audit...';
      messageEl.className = 'alert-banner alert-banner--info';
      try {
        const data = await apiRequest(`/api/admin/audit${params.size ? `?${params}` : ''}`, { noCache: true, skipDedup: true });
        if (request !== state.generation || panel.hidden) return;
        state.page = data.page || 1;
        const perPage = data.per_page || 20;
        state.totalPages = Math.max(1, Math.ceil((data.total || 0) / perPage));
        messageEl.textContent = data.total > 0
          ? `${Number(data.total).toLocaleString('id-ID')} catatan audit ditemukan.`
          : 'Belum ada catatan audit.';
        renderList(data.entries || []);
        pageLabel.textContent = `Halaman ${state.page} dari ${state.totalPages} (${data.total || 0} catatan)`;
        prevBtn.disabled = state.page <= 1;
        nextBtn.disabled = state.page >= state.totalPages;
      } catch (error) {
        if (request === state.generation && !panel.hidden) {
          messageEl.textContent = error.message || 'Gagal memuat riwayat audit.';
          messageEl.className = 'alert-banner alert-banner--error';
        }
      }
    };

    panel.querySelector('[data-audit-apply]').addEventListener('click', () => load(1));
    panel.querySelector('[data-audit-reset]').addEventListener('click', () => {
      typeSelect.value = 'all';
      fromInput.value = '';
      toInput.value = '';
      load(1);
    });
    prevBtn.addEventListener('click', () => { if (state.page > 1) load(state.page - 1); });
    nextBtn.addEventListener('click', () => { if (state.page < state.totalPages) load(state.page + 1); });

    panel._loadAudit = (page = 1) => {
      typeSelect.value = url.searchParams.get('type') || 'all';
      fromInput.value = url.searchParams.get('date_from') || '';
      toInput.value = url.searchParams.get('date_to') || '';
      const requestedPage = Number(url.searchParams.get('page') || '1');
      return load(Number.isFinite(requestedPage) && requestedPage > 0 ? requestedPage : 1);
    };
  }

  await panel._loadAudit();
}
