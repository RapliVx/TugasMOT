import { isSupervisor } from '../../assets/js/core/access.js';
import { apiRequest } from '../../assets/js/core/api.js';
import { renderTemplate } from '../../assets/js/core/templates.js';
import { applyConnectedShapes, observeConnectedShapes } from '../../assets/js/shared/connected-shape.js';
import { initExternalSubmitButtons } from '../../assets/js/shared/dialogs.js';
import { mountFileDropzone } from '../../assets/js/components/ui.js';
import { populateSelectOptions } from '../../assets/js/shared/filters.js';
import { renderPageIntro, renderShell } from '../../assets/js/shared/shell.js';

const STATUS_OPTIONS = {
  tasks: [['all', 'Semua status'], ['pending', 'Pending'], ['approved', 'Disetujui'], ['revision', 'Revisi']],
  attendance: [['all', 'Semua status'], ['missing', 'Belum Absen'], ['pending', 'Menunggu'], ['approved', 'Dikonfirmasi / Disetujui'], ['rejected', 'Izin Ditolak']],
};
const IMPORT_HEADERS = ['Baris CSV', 'Username', 'Nama siswa', 'Tanggal', 'Jenis', 'Status', 'Waktu masuk (WIB)', 'Alasan', 'Catatan pembimbing', 'Hasil validasi'];

function message(element, text, variant = 'info') {
  element.textContent = text;
  element.className = `alert-banner alert-banner--${variant}`;
  element.hidden = !text;
}

function renderTable(table, headers, rows) {
  const head = document.createElement('thead');
  const headerRow = document.createElement('tr');
  headers.forEach((label) => {
    const th = document.createElement('th');
    th.scope = 'col';
    th.textContent = label;
    headerRow.appendChild(th);
  });
  head.appendChild(headerRow);
  const body = document.createElement('tbody');
  rows.forEach((row) => {
    const tr = document.createElement('tr');
    row.forEach((value) => {
      const td = document.createElement('td');
      td.textContent = value == null || value === '' ? '-' : String(value);
      tr.appendChild(td);
    });
    body.appendChild(tr);
  });
  table.replaceChildren(head, body);
}

function selectedReport(params) {
  return params.get('report') === 'attendance' ? 'attendance' : 'tasks';
}

function queryFor(filters) {
  const params = new URLSearchParams();
  ['user_id', 'status', 'date_from', 'date_to', 'type'].forEach((key) => {
    const value = filters[key];
    if (value != null && value !== '' && value !== 'all') params.set(key, String(value));
  });
  return params;
}

function initPage(panel) {
  const find = (selector) => panel.querySelector(selector);
  const form = find('[data-export-form]');
  const input = (name) => form.elements.namedItem(name);
  const exportMessage = find('[data-export-message]');
  const download = find('[data-export-download]');
  const exportProgress = find('[data-export-progress]');
  const exportWrap = find('[data-export-table-wrap]');
  let exportGeneration = 0;
  let exportBusy = false;
  let serverDate = '';
  let activeReport = 'tasks';
  let exportData = null;

  const disableDownload = () => {
    download.removeAttribute('href');
    download.setAttribute('aria-disabled', 'true');
    download.setAttribute('tabindex', '-1');
  };
  const invalidateExport = () => {
    exportGeneration += 1;
    exportData = null;
    disableDownload();
    exportWrap.hidden = true;
    message(exportMessage, 'Filter berubah. Tampilkan pratinjau untuk memperbarui data unduhan.');
  };
  const exportLoading = (busy) => {
    exportBusy = busy;
    exportProgress.hidden = !busy;
    form.querySelectorAll('input, select, m-button').forEach((el) => { el.disabled = busy; });
    form.setAttribute('aria-busy', String(busy));
  };
  const setMode = (report, { reset = false } = {}) => {
    activeReport = report;
    input('report').value = report;
    input('status').replaceChildren(...STATUS_OPTIONS[report].map(([value, label]) => new Option(label, value)));
    find('[data-export-type]').hidden = report !== 'attendance';
    find('[data-export-hint]').textContent = report === 'attendance'
      ? 'Tanggal dan waktu dalam WIB. Kosongkan rentang tanggal untuk seluruh data absensi; Belum Absen berarti belum ada catatan, bukan alpha.'
      : 'Tanggal mengikuti tanggal penyelesaian tugas. Kosongkan rentang tanggal untuk seluruh riwayat tugas.';
    input('date_from').required = false;
    input('date_to').required = false;
    input('date_from').max = report === 'attendance' ? serverDate : '';
    input('date_to').max = report === 'attendance' ? serverDate : '';
    if (reset) {
      input('date_from').value = '';
      input('date_to').value = '';
      input('type').value = 'all';
      input('user_id').value = '';
    }
    applyConnectedShapes(find('.export-fields'));
  };
  const readFilters = () => {
    const filters = Object.fromEntries(['status', 'user_id', 'date_from', 'date_to'].map((name) => [name, input(name).value]));
    if (activeReport === 'attendance') filters.type = input('type').value;
    return filters;
  };
  const loadExport = async () => {
    if (!form.reportValidity()) return;
    const generation = ++exportGeneration;
    const report = activeReport;
    const qs = queryFor(readFilters());
    disableDownload();
    exportWrap.hidden = true;
    exportLoading(true);
    message(exportMessage, 'Memuat pratinjau laporan...');
    try {
      const endpoint = report === 'attendance' ? '/api/admin/attendance/export-preview' : '/api/admin/monitor/export-preview';
      const data = await apiRequest(`${endpoint}?${qs}`, { noCache: true, skipDedup: true });
      if (generation !== exportGeneration || panel.hidden) return;
      exportData = data;
      serverDate = data.server_date || serverDate;
      const filters = data.filters || readFilters();
      const memberValue = String(filters.user_id || '');
      populateSelectOptions(input('user_id'), data.members || [], {
        emptyLabel: 'Semua siswa',
        value: memberValue,
        getLabel: (member) => `${member.name}${Number(member.is_active ?? 1) === 0 ? ' (nonaktif)' : ''}`,
        fallbackPrefix: 'Siswa',
      });
      ['user_id', 'status', 'date_from', 'date_to', ...(report === 'attendance' ? ['type'] : [])].forEach((key) => {
        input(key).value = filters[key] == null || filters[key] === '' ? (key === 'status' || key === 'type' ? 'all' : '') : String(filters[key]);
      });
      input('date_from').max = report === 'attendance' ? serverDate : '';
      input('date_to').max = report === 'attendance' ? serverDate : '';
      const normalized = queryFor(filters);
      const pathParams = new URLSearchParams(normalized);
      if (report === 'attendance') pathParams.set('report', 'attendance');
      const path = `/admin/export${pathParams.size ? `?${pathParams}` : ''}`;
      if (window.location.pathname === '/admin/export') window.history.replaceState({}, '', path);
      const preview = (data.preview || []).slice(0, 10);
      const total = Number(data.total || 0);
      renderTable(find('[data-export-table]'), data.headers || [], preview);
      exportWrap.hidden = preview.length === 0;
      message(exportMessage, total > 0 ? `${total.toLocaleString('id-ID')} baris cocok. Menampilkan ${preview.length} baris pertama; unduhan memuat seluruh hasil.` : 'Tidak ada data yang cocok dengan filter ini.');
      if (total > 0) {
        const exportPath = report === 'attendance' ? '/admin/attendance/export' : '/admin/monitor/export';
        download.setAttribute('href', `${exportPath}${normalized.size ? `?${normalized}` : ''}`);
        download.setAttribute('aria-disabled', 'false');
        download.removeAttribute('tabindex');
      }
    } catch (error) {
      if (generation === exportGeneration && !panel.hidden) message(exportMessage, error.message || 'Gagal memuat pratinjau.', 'error');
    } finally {
      if (generation === exportGeneration) exportLoading(false);
    }
  };

  form.addEventListener('submit', (event) => { event.preventDefault(); if (!exportBusy) loadExport(); });
  form.addEventListener('change', (event) => {
    if (event.target === input('report')) setMode(input('report').value, { reset: true });
    invalidateExport();
  });
  form.addEventListener('input', invalidateExport);
  download.addEventListener('click', (event) => {
    if (download.getAttribute('aria-disabled') === 'true' || exportBusy || !exportData) event.preventDefault();
  });

  const importForm = find('[data-import-form]');
  importForm.closest('section').hidden = !isSupervisor();
  const importMessage = find('[data-import-message]');
  const importProgress = find('[data-import-progress]');
  const confirmButton = find('[data-import-confirm]');
  const dialog = find('[data-import-dialog]');
  const saveButton = find('[data-import-save]');
  const cancelButton = find('[data-import-cancel]');
  let importBusy = false;
  let importGeneration = 0;
  let checkedFile = null;
  let previewToken = null;
  let importTotal = 0;
  let importExisting = 0;
  let fileInput = null;
  let csvDropzone = { sync() {}, clear() {}, setError() {} };
  const clearImport = () => {
    importGeneration += 1;
    checkedFile = null;
    previewToken = null;
    importTotal = 0;
    importExisting = 0;
    confirmButton.disabled = true;
    find('[data-import-table-wrap]').hidden = true;
    find('[data-import-errors]').hidden = true;
    message(importMessage, 'Berkas berubah. Periksa CSV sebelum mengimpor.');
    dialog.close?.();
  };
  const dropzoneReady = mountFileDropzone(find('[data-ref="csv-dropzone-slot"]'), {
    id: 'import_csv_file',
    name: 'csv_file',
    accept: '.csv,text/csv',
    required: true,
    describedBy: 'import-file-hint',
    idleTitle: 'Pilih berkas CSV atau seret ke sini',
    idleHint: 'Format UTF-8 (.csv), maksimal 1 MiB',
    clearLabel: 'Batalkan berkas CSV',
    onChange: () => clearImport(),
    onClear: () => clearImport(),
  }).then((mounted) => {
    fileInput = mounted.input;
    csvDropzone = mounted.dropzone;
  });
  const importLoading = (busy) => {
    importBusy = busy;
    importProgress.hidden = !busy;
    importForm.setAttribute('aria-busy', String(busy));
    importForm.querySelectorAll('input, m-button').forEach((el) => { el.disabled = busy; });
    confirmButton.disabled = busy || !checkedFile || !previewToken;
    saveButton.disabled = busy;
    cancelButton.disabled = busy;
  };
  const showImport = (data) => {
    const rows = data.rows || [];
    const errors = data.errors || [];
    const errorList = find('[data-import-errors]');
    errorList.replaceChildren(...errors.map((error) => {
      const li = document.createElement('li');
      li.textContent = typeof error === 'string' ? error : JSON.stringify(error);
      return li;
    }));
    errorList.hidden = errors.length === 0;
    renderTable(find('[data-import-table]'), IMPORT_HEADERS, rows.map((row) => [row.line, row.username, row.member_name, row.attendance_date, row.type, row.status, row.check_in_at, row.reason, row.admin_note, (row.errors || []).length ? row.errors.join(' ') : (row.existing ? 'Valid, akan diperbarui' : 'Valid, data baru')]));
    find('[data-import-table-wrap]').hidden = rows.length === 0;
    importTotal = Number(data.total || rows.length);
    importExisting = rows.filter((row) => row.existing === true && !(row.errors || []).length).length;
  };
  importForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (importBusy || !importForm.reportValidity()) return;
    const file = fileInput.files?.[0];
    clearImport();
    if (!file || !/\.csv$/i.test(file.name) || file.size === 0 || file.size > 1_048_576) {
      message(importMessage, 'Pilih berkas .csv yang tidak kosong, maksimal 1 MiB.', 'error');
      return;
    }
    const generation = ++importGeneration;
    importLoading(true);
    message(importMessage, 'Memeriksa seluruh baris CSV, belum ada data yang disimpan...');
    try {
      const body = new FormData();
      body.append('csv_file', file);
      const data = await apiRequest('/api/admin/attendance/import-preview', { method: 'POST', body });
      if (generation !== importGeneration) return;
      showImport(data);
      if (data.valid === true && data.preview_token && importTotal > 0) {
        checkedFile = file;
        previewToken = data.preview_token;
        const summary = importExisting > 0
          ? `${importTotal - importExisting} data baru, ${importExisting} diperbarui`
          : `${importTotal} data baru`;
        message(importMessage, `${importTotal} baris valid dan siap diimpor (${summary}). Periksa pratinjau, lalu pilih Impor Absensi.`, 'success');
      } else {
        message(importMessage, 'CSV belum dapat diimpor. Perbaiki seluruh kesalahan, lalu unggah dan periksa ulang.', 'error');
      }
    } catch (error) {
      if (generation !== importGeneration) return;
      if (error.data?.rows || error.data?.errors) showImport(error.data);
      message(importMessage, error.message || 'Gagal memeriksa CSV.', 'error');
    } finally {
      if (generation === importGeneration) importLoading(false);
    }
  });
  confirmButton.addEventListener('click', () => {
    if (importBusy || panel.hidden || !checkedFile || !previewToken || fileInput.files?.[0] !== checkedFile) return;
    find('[data-import-confirm-summary]').textContent = importExisting > 0
      ? `Simpan ${importTotal} catatan absensi dari ${checkedFile.name}? ${importExisting} catatan yang sudah ada akan diperbarui.`
      : `Simpan ${importTotal} catatan absensi dari ${checkedFile.name}?`;
    message(find('[data-import-dialog-error]'), '', 'error');
    dialog.show?.();
  });
  cancelButton.addEventListener('click', () => { if (!importBusy) dialog.close?.(); });
  dialog.addEventListener('cancel', (event) => { if (importBusy) event.preventDefault(); });
  saveButton.addEventListener('click', async () => {
    if (importBusy || panel.hidden || !checkedFile || !previewToken || fileInput.files?.[0] !== checkedFile) return;
    importLoading(true);
    message(find('[data-import-dialog-error]'), '', 'error');
    message(importMessage, 'Menyimpan seluruh absensi dan riwayat audit...');
    try {
      const body = new FormData();
      body.append('csv_file', checkedFile);
      body.append('preview_token', previewToken);
      body.append('confirmed', '1');
      const data = await apiRequest('/api/admin/attendance/import', { method: 'POST', body });
      previewToken = null;
      checkedFile = null;
      dialog.close?.();
      fileInput.value = '';
      csvDropzone.sync();
      message(importMessage, data.message || `${data.imported} data baru dan ${data.updated} data diperbarui.`, 'success');
      if (!panel.hidden && activeReport === 'attendance') await loadExport();
    } catch (error) {
      if (error.data?.rows || error.data?.errors) showImport(error.data);
      const text = error.message || 'Gagal mengimpor absensi. Tidak ada baris yang disimpan.';
      message(importMessage, text, 'error');
      message(find('[data-import-dialog-error]'), text, 'error');
      if ([409, 422].includes(error.status)) {
        previewToken = null;
        checkedFile = null;
        dialog.close?.();
        message(importMessage, `${text} Periksa CSV lagi sebelum mencoba impor.`, 'error');
      }
    } finally {
      importLoading(false);
    }
  });
  initExternalSubmitButtons(panel);
  observeConnectedShapes(find('.export-fields'));
  return async (url) => {
    await dropzoneReady;
    // A new route visit invalidates older requests without discarding a checked import file.
    exportGeneration += 1;
    exportLoading(false);
    setMode(selectedReport(url.searchParams));
    ['user_id', 'date_from', 'date_to', 'status', 'type'].forEach((key) => {
      const value = url.searchParams.get(key) || (key === 'status' || key === 'type' ? 'all' : '');
      if (key === 'user_id' && value && ![...input(key).options].some((option) => option.value === value)) input(key).add(new Option(`Siswa #${value}`, value));
      input(key).value = value;
    });
    if (activeReport === 'attendance' && url.searchParams.has('attendance_date') && !url.searchParams.has('date_from') && !url.searchParams.has('date_to')) {
      input('date_from').value = url.searchParams.get('attendance_date');
      input('date_to').value = url.searchParams.get('attendance_date');
    }
    await loadExport();
  };
}

export async function renderAdminExportPage(panel, url) {
  await renderShell({ pageTitle: 'Ekspor dan Impor', activeNav: 'export', exportQuery: url.search.replace(/^\?/, '') });
  if (!panel.dataset.mounted) {
    panel.replaceChildren(await renderTemplate('modules/admin-export/page.html'));
    await renderPageIntro(panel.querySelector('[data-ref="intro-slot"]'), 'Ekspor dan Impor', 'Unduh laporan tugas dan absensi, atau tambahkan absensi melalui CSV dengan validasi sebelum disimpan.');
    panel._loadExportPage = initPage(panel);
    panel.dataset.mounted = '1';
  }
  await panel._loadExportPage(url);
  if (url.hash === '#import-heading') {
    panel.querySelector('[aria-labelledby="import-heading"]')?.scrollIntoView({ block: 'start' });
  }
}
