import { mountPagination, renderStatStrip, renderStatusPill } from '../../assets/js/components/ui.js';
import { isTeacher } from '../../assets/js/core/access.js';
import { apiRequest } from '../../assets/js/core/api.js';
import { navigate, setFlash } from '../../assets/js/core/state.js';
import { renderTemplate } from '../../assets/js/core/templates.js';
import { displayDate, node } from '../../assets/js/shared/attendance.js';
import { observeConnectedShapes } from '../../assets/js/shared/connected-shape.js';
import { bindDebouncedSearch, bindFilterChips, createFilterStore, syncFilterChips } from '../../assets/js/shared/filters.js';
import { flushFlashMessages, renderPageIntro, renderShell } from '../../assets/js/shared/shell.js';
import { renderEmptyState } from '../../assets/js/shared/task-list.js';
import { openVisitRevisionDialog, openVisitSignatureCanvas } from '../../assets/js/shared/visit-signature.js';

function icon(name) {
  const el = node('span', name, 'material-symbols-outlined');
  el.setAttribute('aria-hidden', 'true');
  return el;
}

function makeButton(label, handler, variant = 'tonal', className = '') {
  const btn = node('m-button', label, className);
  btn.setAttribute('type', 'button');
  btn.setAttribute('variant', variant);
  btn.addEventListener('click', handler);
  return btn;
}

function signatureTile(roleTitle, signature, fallbackName) {
  const tile = node('div', '', `visit-sig-tile${signature ? ' visit-sig-tile--signed' : ''}`);
  const head = node('div', '', 'visit-sig-tile__head');
  head.append(icon(signature ? 'verified' : 'pending'), node('span', roleTitle));
  tile.append(head);

  if (signature) {
    tile.append(node('p', `${signature.signer_name} | ${signature.signed_at_label || displayDate(signature.signed_at)}`, 'visit-sig-tile__meta'));
    const img = node('img', '', 'visit-sig-tile__img');
    img.src = signature.url;
    img.alt = `Tanda tangan ${roleTitle}`;
    img.loading = 'lazy';
    tile.append(img);
  } else {
    tile.append(node('p', `${fallbackName || '-'} | Belum ditandatangani`, 'visit-sig-tile__meta'));
  }
  return tile;
}

async function buildVisitCard(visit, { onSign, onRevision, onDelete, onHistory }) {
  const card = node('m-card', '', 'task-card visit-card');
  card.setAttribute('variant', 'filled');
  card.setAttribute('full-width', '');
  card.setAttribute('actions-align', 'end');
  card.setAttribute('headline', visit.location || `Kunjungan PKL #${visit.id}`);
  card.setAttribute('subhead', `${displayDate(visit.visit_date)} | Versi ${visit.version}`);

  const body = node('div', '', 'task-card__body');
  const pill = await renderStatusPill({
    modifier: visit.status_modifier || 'missing',
    icon: visit.status_icon || 'draft',
    label: visit.status_label || visit.status,
  });
  body.append(pill);

  const metaRow = node('div', '', 'visit-card__meta-row');
  const teacherMeta = node('span', '', 'visit-card__meta-item');
  teacherMeta.append(icon('co_present'), node('span', `Diterbitkan oleh Guru: ${visit.teacher_name}`));
  const supervisorMeta = node('span', '', 'visit-card__meta-item');
  supervisorMeta.append(icon('verified_user'), node('span', `Pengesah (Pembimbing PKL): ${visit.supervisor_name}`));
  metaRow.append(teacherMeta, supervisorMeta);
  body.append(metaRow);

  if (visit.students?.length) {
    const studentsWrap = node('div', '', 'visit-card__students');
    visit.students.forEach((student) => {
      const chip = node('span', '', 'visit-student-chip');
      chip.append(icon('school'), node('span', student.name));
      studentsWrap.append(chip);
    });
    body.append(studentsWrap);
  }

  if (visit.agenda) {
    const agendaSec = node('div', '', 'visit-card__section');
    agendaSec.append(
      node('span', 'Agenda / Tujuan Kunjungan', 'visit-card__section-label'),
      node('p', visit.agenda, 'task-card__desc attendance-text')
    );
    body.append(agendaSec);
  }

  const summarySec = node('div', '', 'visit-card__section');
  summarySec.append(node('span', 'Hasil Kunjungan (Guru Pembimbing)', 'visit-card__section-label'));
  if (visit.summary) {
    summarySec.append(node('p', visit.summary, 'task-card__desc attendance-text'));
  } else {
    summarySec.append(node('p', 'Hasil kunjungan akan ditulis oleh guru pembimbing setelah kunjungan dilaksanakan.', 'field-hint'));
  }
  body.append(summarySec);

  if (visit.follow_up) {
    const followSec = node('div', '', 'visit-card__section');
    followSec.append(
      node('span', 'Tindak Lanjut', 'visit-card__section-label'),
      node('p', visit.follow_up, 'task-card__desc attendance-text')
    );
    body.append(followSec);
  }

  if (visit.supervisor_feedback) {
    const box = node('div', '', 'admin-note-box');
    const title = node('span', '', 'admin-note-box__title');
    title.append(icon(visit.status === 'revision' ? 'edit_note' : 'comment'), node('span', visit.status === 'revision' ? 'Catatan Revisi Pembimbing PKL' : 'Tanggapan Pembimbing PKL'));
    box.append(title, node('span', visit.supervisor_feedback, 'attendance-text'));
    body.append(box);
  }

  if (visit.attachment_url) {
    const link = node('a', '', 'attachment-link');
    link.href = visit.attachment_url;
    link.target = '_blank';
    link.rel = 'noopener';
    link.append(icon('attach_file'), node('span', visit.attachment_name || 'Lihat lampiran bukti'));
    body.append(link);
  }

  const sigGrid = node('div', '', 'visit-signatures-grid');
  sigGrid.append(
    signatureTile('TTD Guru Pembimbing', visit.teacher_signature, visit.teacher_name),
    signatureTile('TTD Pembimbing PKL', visit.supervisor_signature, visit.supervisor_name)
  );
  body.append(sigGrid);

  card.append(body);

  const actions = node('div', '', 'card-action-group');
  actions.slot = 'actions';
  actions.dataset.connected = 'row';

  if (isTeacher()) {
    if (visit.status === 'scheduled') {
      const resultLink = node('a', 'Tulis Hasil', 'btn-link btn-link--filled');
      resultLink.setAttribute('href', `/visits/edit/${visit.id}?mode=result`);
      resultLink.setAttribute('data-link', '');
      actions.append(resultLink);
      if (visit.can_edit) {
        const editLink = node('a', 'Ubah Jadwal', 'btn-link btn-link--tonal');
        editLink.setAttribute('href', `/visits/edit/${visit.id}`);
        editLink.setAttribute('data-link', '');
        actions.append(editLink);
      }
    } else if (visit.status === 'draft') {
      if (visit.can_sign) {
        actions.append(makeButton('Tanda Tangani', () => onSign(visit), 'filled'));
      }
      if (visit.can_edit) {
        const editLink = node('a', 'Ubah Hasil', 'btn-link btn-link--tonal');
        editLink.setAttribute('href', `/visits/edit/${visit.id}?mode=result`);
        editLink.setAttribute('data-link', '');
        actions.append(editLink);
      }
    } else if (visit.status === 'revision') {
      if (visit.can_edit) {
        const editLink = node('a', 'Perbaiki Hasil', 'btn-link btn-link--filled');
        editLink.setAttribute('href', `/visits/edit/${visit.id}?mode=result`);
        editLink.setAttribute('data-link', '');
        actions.append(editLink);
      }
      if (visit.can_sign) {
        actions.append(makeButton('Tanda Tangani', () => onSign(visit), 'tonal'));
      }
    } else if (visit.can_edit) {
      const editLink = node('a', 'Ubah', 'btn-link btn-link--tonal');
      editLink.setAttribute('href', `/visits/edit/${visit.id}?mode=result`);
      editLink.setAttribute('data-link', '');
      actions.append(editLink);
    }
    if (visit.can_delete) {
      actions.append(makeButton('Hapus', () => onDelete(visit), 'tonal', 'card-action-group__danger'));
    }
  } else {
    if (visit.can_sign) {
      actions.append(makeButton('Sahkan & TTD', () => onSign(visit), 'filled'));
    }
    if (visit.can_request_revision) {
      actions.append(makeButton('Minta Revisi', () => onRevision(visit), 'tonal', 'card-action-group__danger'));
    }
  }
  actions.append(makeButton('Riwayat', () => onHistory(visit), 'tonal'));
  const printLink = node('a', 'Cetak', 'btn-link btn-link--tonal');
  printLink.setAttribute('href', visit.print_url);
  printLink.setAttribute('target', '_blank');
  printLink.setAttribute('rel', 'noopener');
  actions.append(printLink);

  card.append(actions);
  return card;
}

export async function renderVisitsPage(panel, url) {
  const teacher = isTeacher();
  await renderShell({
    pageTitle: 'Kunjungan PKL',
    activeNav: 'visits',
  });

  if (!panel._visits) {
    panel._visits = mount(panel);
  }
  const state = await panel._visits;
  state.url = url;
  await state.syncRole();
  await state.load();
}

async function mount(panel) {
  const [pageFrag, deleteFrag, historyFrag] = await Promise.all([
    renderTemplate('modules/visits/page.html'),
    renderTemplate('components/delete-dialog.html'),
    renderTemplate('components/history-dialog.html'),
  ]);
  panel.replaceChildren(pageFrag, deleteFrag, historyFrag);

  const introSlot = panel.querySelector('[data-ref="intro-slot"]');
  const hintEl = panel.querySelector('[data-visit-hint]');
  const statsEl = panel.querySelector('[data-visit-stats]');
  const createBtn = panel.querySelector('[data-visit-create]');
  const draftChip = panel.querySelector('[data-visit-chip-draft]');
  const pendingChip = panel.querySelector('[data-visit-chip-pending]');
  const chipsEl = panel.querySelector('[data-visit-filter-chips]');
  const dateFrom = panel.querySelector('[data-visit-date-from]');
  const dateTo = panel.querySelector('[data-visit-date-to]');
  const searchInput = panel.querySelector('[data-visit-search]');
  const listEl = panel.querySelector('[data-visit-list]');
  const messageEl = panel.querySelector('[data-visit-message]');
  const loadingBar = panel.querySelector('[data-ref="loading-bar"]');
  const pagination = await mountPagination(panel.querySelector('[data-ref="pagination-slot"]'), { ariaLabel: 'Halaman kunjungan PKL' });

  const deleteDialog = panel.querySelector('#delete-dialog');
  const deleteTitle = panel.querySelector('#delete-task-title');
  const deleteConfirmBtn = panel.querySelector('[data-submit-form="delete-form"]');
  const historyDialog = panel.querySelector('[data-history-dialog]');
  const historyContent = historyDialog.querySelector('[data-history-content]');
  if (deleteDialog) deleteDialog.setAttribute('headline', 'Hapus kunjungan?');

  const store = createFilterStore({
    basePath: '/visits',
    schema: {
      status: { default: 'all' },
      date_from: { default: '' },
      date_to: { default: '' },
      search: { default: '' },
    },
  });

  const state = {
    url: new URL(window.location.href),
    generation: 0,
    historyGeneration: 0,
    filters: { status: 'all', date_from: '', date_to: '', search: '' },
    page: 1,
    totalPages: 1,
    deleteTarget: null,
  };

  const syncRole = async () => {
    const teacher = isTeacher();
    createBtn.hidden = !teacher;
    if (draftChip) draftChip.hidden = !teacher;
    if (pendingChip) pendingChip.hidden = !teacher;
    if (hintEl) {
      hintEl.textContent = teacher
        ? 'Anda menulis dan menerbitkan berita acara kunjungan; pembimbing PKL memeriksa dan mengesahkan dengan tanda tangan ganda.'
        : 'Berita acara kunjungan ditulis dan diterbitkan oleh guru pembimbing. Periksa isi laporan lalu minta revisi atau sahkan dengan tanda tangan.';
    }
    await renderPageIntro(
      introSlot,
      'Kunjungan PKL',
      teacher
        ? 'Terbitkan dan kelola berita acara kunjungan monitoring untuk ditandatangani bersama pembimbing PKL.'
        : 'Periksa, beri tanggapan, dan sahkan berita acara kunjungan yang diterbitkan guru pembimbing.'
    );
  };
  state.syncRole = syncRole;
  await syncRole();

  const closeDelete = () => {
    state.deleteTarget = null;
    if (typeof deleteDialog.close === 'function') deleteDialog.close();
    else deleteDialog.removeAttribute('open');
  };
  deleteDialog.querySelectorAll('[data-close-dialog]').forEach((btn) => btn.addEventListener('click', closeDelete));
  deleteConfirmBtn.addEventListener('click', async () => {
    const target = state.deleteTarget;
    if (!target) return;
    deleteConfirmBtn.disabled = true;
    try {
      const result = await apiRequest(`/api/visits/${target.id}/delete`, { method: 'POST', noCache: true, skipDedup: true });
      closeDelete();
      setFlash('success', result.message || 'Draf kunjungan berhasil dihapus.');
      await flushFlashMessages();
      await state.load();
    } catch (error) {
      closeDelete();
      messageEl.className = 'alert-banner alert-banner--error';
      messageEl.setAttribute('role', 'alert');
      messageEl.textContent = error.message || 'Gagal menghapus draf kunjungan.';
    } finally {
      deleteConfirmBtn.disabled = false;
    }
  });

  const closeHistory = () => {
    state.historyGeneration++;
    if (typeof historyDialog.close === 'function') historyDialog.close();
    else historyDialog.removeAttribute('open');
  };
  historyDialog.querySelectorAll('[data-close-dialog]').forEach((btn) => btn.addEventListener('click', closeHistory));
  historyDialog.addEventListener('close', () => { state.historyGeneration++; });

  const openHistory = async (visit) => {
    const req = ++state.historyGeneration;
    historyDialog.setAttribute('headline', `Riwayat Kunjungan #${visit.id}`);
    historyContent.replaceChildren(node('p', 'Memuat riwayat...'));
    historyDialog.show();
    try {
      const data = await apiRequest(`/api/visits/${visit.id}/history`, { noCache: true, skipDedup: true });
      if (req !== state.historyGeneration) return;
      const entries = data.history || [];
      if (!entries.length) {
        historyContent.replaceChildren(node('p', 'Belum ada riwayat perubahan.'));
        return;
      }
      historyContent.replaceChildren(...entries.map((log) => {
        const item = node('section', '', 'attendance-history-entry');
        item.append(
          node('h3', `${log.action_label} oleh ${log.actor_name}`),
          node('p', log.created_at_label || '')
        );
        if (log.note) item.append(node('p', log.note, 'attendance-text'));
        return item;
      }));
    } catch (error) {
      if (req === state.historyGeneration) {
        historyContent.replaceChildren(node('p', error.message || 'Gagal memuat riwayat.'));
      }
    }
  };

  const openSign = (visit) => {
    const teacher = isTeacher();
    openVisitSignatureCanvas({
      headline: teacher ? 'Tanda tangani kunjungan' : 'Sahkan berita acara kunjungan',
      metaTitle: visit.location || `Kunjungan PKL #${visit.id}`,
      metaSub: `${displayDate(visit.visit_date)} | ${teacher ? `Pembimbing: ${visit.supervisor_name}` : `Guru: ${visit.teacher_name}`}`,
      metaHint: teacher
        ? 'Setelah ditandatangani, laporan akan diteruskan ke pembimbing PKL untuk pengesahan.'
        : 'Pengesahan akan mengunci berita acara kunjungan ini pada versi saat ini.',
      acknowledgementLabel: teacher
        ? 'Saya memastikan data kunjungan ini benar dan mengirimkannya ke pembimbing PKL.'
        : 'Saya telah memeriksa laporan kunjungan ini dan mengesahkannya.',
      submitLabel: teacher ? 'Tanda Tangani & Kirim' : 'Sahkan & Tanda Tangani',
      includeFeedback: !teacher,
      onSubmit: async ({ signature, supervisor_feedback }) => {
        const body = { version: visit.version, signature };
        if (!teacher) body.supervisor_feedback = supervisor_feedback;
        const result = await apiRequest(`/api/visits/${visit.id}/sign`, {
          method: 'POST',
          noCache: true,
          skipDedup: true,
          body,
        });
        setFlash('success', result.message || 'Tanda tangan kunjungan berhasil disimpan.');
        await flushFlashMessages();
        await state.load();
      },
    });
  };

  const openRevision = (visit) => {
    openVisitRevisionDialog(visit, {
      onSaved: async (result) => {
        setFlash('success', result.message || 'Permintaan revisi dikirim.');
        await flushFlashMessages();
        await state.load();
      },
    });
  };

  const openDelete = (visit) => {
    state.deleteTarget = visit;
    if (deleteTitle) deleteTitle.textContent = visit.location || `Kunjungan ${displayDate(visit.visit_date)}`;
    deleteDialog.show();
  };

  const applyFilters = (next, page = 1, push = true) => {
    const params = store.toParams(next);
    if (page > 1) params.set('page', String(page));
    const qs = params.toString();
    const target = `/visits${qs ? `?${qs}` : ''}`;
    if (push) window.history.pushState({}, '', target);
    else window.history.replaceState({}, '', target);
    state.url = new URL(target, window.location.origin);
    state.load();
  };

  const searchControl = bindDebouncedSearch(searchInput, (value) => {
    applyFilters({ ...state.filters, search: value }, 1, false);
  });

  bindFilterChips(chipsEl, (status) => {
    applyFilters({ ...state.filters, status: status || 'all', search: searchInput.value.trim() }, 1, true);
  });

  const onDateChange = () => {
    applyFilters({
      ...state.filters,
      date_from: dateFrom.value.trim(),
      date_to: dateTo.value.trim(),
      search: searchInput.value.trim(),
    }, 1, true);
  };
  dateFrom.addEventListener('change', onDateChange);
  dateTo.addEventListener('change', onDateChange);

  pagination.prevBtn.addEventListener('click', () => {
    if (state.page > 1) applyFilters(state.filters, state.page - 1, true);
  });
  pagination.nextBtn.addEventListener('click', () => {
    if (state.page < state.totalPages) applyFilters(state.filters, state.page + 1, true);
  });

  state.load = async () => {
    const request = ++state.generation;
    const target = new URL(state.url);
    loadingBar.hidden = false;
    panel.setAttribute('aria-busy', 'true');
    try {
      const data = await apiRequest(`/api/visits${target.search}`, { noCache: true, skipDedup: true });
      if (request !== state.generation || panel.hidden || !panel.isConnected) return;

      state.filters = data.filters || state.filters;
      state.page = data.page || 1;
      const perPage = data.per_page || 20;
      state.totalPages = Math.max(1, Math.ceil((data.total || 0) / perPage));

      syncFilterChips(chipsEl, state.filters.status || 'all');
      if (document.activeElement !== dateFrom) dateFrom.value = state.filters.date_from || '';
      if (document.activeElement !== dateTo) dateTo.value = state.filters.date_to || '';
      searchControl.setValue(state.filters.search || '');

      const counts = data.counts || {};
      const teacher = isTeacher();
      await renderStatStrip(statsEl, [
        { label: 'Total Kunjungan', value: counts.total ?? 0, modifier: '' },
        { label: teacher ? 'Perlu Aksi Guru' : 'Menunggu TTD Saya', value: counts.action_needed ?? 0, modifier: (counts.action_needed ?? 0) > 0 ? 'attention' : '' },
        { label: teacher ? 'Menunggu Pembimbing' : 'Dijadwalkan / Revisi', value: counts.pending_other ?? 0, modifier: 'pending' },
        { label: 'Sah / Selesai', value: counts.completed ?? 0, modifier: 'approved' },
      ]);

      const cards = await Promise.all((data.visits || []).map((visit) => buildVisitCard(visit, {
        onSign: openSign,
        onRevision: openRevision,
        onDelete: openDelete,
        onHistory: openHistory,
      })));
      listEl.replaceChildren(...cards);
      if (!cards.length) {
        const hasFilter = state.filters.status !== 'all' || state.filters.date_from || state.filters.date_to || state.filters.search;
        await renderEmptyState(listEl, {
          icon: 'assignment_ind',
          title: hasFilter ? 'Tidak ada kunjungan yang cocok' : 'Belum ada catatan kunjungan PKL',
          body: hasFilter
            ? 'Ubah filter status, rentang tanggal, atau kata kunci pencarian.'
            : (teacher ? 'Terbitkan berita acara kunjungan pertama untuk ditandatangani bersama pembimbing PKL.' : 'Kunjungan yang diterbitkan guru pembimbing akan muncul di halaman ini.'),
          ...(!hasFilter && teacher ? { actionHref: '/visits/create', actionLabel: 'Terbitkan Kunjungan', actionVariant: 'filled' } : {}),
        });
      }
      observeConnectedShapes(listEl);
      pagination.update(state.page, state.totalPages, data.total || 0);

      messageEl.className = 'alert-banner alert-banner--info';
      messageEl.setAttribute('role', 'status');
      messageEl.textContent = data.total > 0
        ? `Menampilkan ${cards.length} dari ${data.total} berita acara kunjungan.`
        : 'Belum ada berita acara kunjungan sesuai filter.';
    } catch (error) {
      if (request === state.generation && !panel.hidden) {
        messageEl.className = 'alert-banner alert-banner--error';
        messageEl.setAttribute('role', 'alert');
        messageEl.textContent = error.message || 'Gagal memuat daftar kunjungan PKL.';
      }
    } finally {
      if (request === state.generation) {
        loadingBar.hidden = true;
        panel.setAttribute('aria-busy', 'false');
      }
    }
  };

  return state;
}
