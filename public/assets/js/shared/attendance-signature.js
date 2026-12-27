import { attendanceRequest, canSignAttendance, displayDate, node } from './attendance.js';

/** A fresh drawing and explicit acknowledgement are required for every record. */
export function openAttendanceSignature(entry, { onSaved = () => {} } = {}) {
  const entries = Array.isArray(entry) ? entry : [entry];
  if (!entries.length || entries.some((item) => !item?.id || !item?.version)) return;
  return openSignatureDialog(entries, onSaved);
}

function openSignatureDialog(initialEntries, onSaved) {
  const batch = initialEntries.length > 1;
  let entries = [...initialEntries];
  const initialMap = new Map(initialEntries.map((item) => [String(item.id), item]));
  const completed = new Set();
  const idOf = (item) => String(typeof item === 'object' ? item.id : item);

  const dialog = node('m-dialog');
  dialog.setAttribute('headline', batch ? 'Paraf semua absensi' : 'Tanda tangani absensi');
  dialog.setAttribute('divider', '');
  dialog.dataset.attendanceSignature = batch ? 'batch' : '';

  const content = node('div', '', 'dialog-stack');
  const summaryText = node('p', '');
  const reviewList = batch ? node('div', '', 'attendance-signature-review') : null;

  let saveLabel = batch ? 'Paraf semua' : 'Sahkan dan tanda tangani';
  let busy = false;

  const updateSummary = () => {
    if (batch) {
      summaryText.textContent = `${entries.length} absensi dipilih. Satu tanda tangan diterapkan sebagai paraf pada tiap catatan yang masih sah; setiap catatan tetap menyimpan snapshot dan riwayat sendiri.`;
    } else if (entries[0]) {
      const typeLabel = entries[0].type === 'leave' ? 'Izin' : (entries[0].type === 'present' ? 'Masuk' : '');
      summaryText.textContent = `${entries[0].member_name || 'Siswa'} | ${displayDate(entries[0].attendance_date)}${typeLabel ? ` | ${typeLabel}` : ''}`;
    }
  };

  const renderReviewList = () => {
    if (!reviewList) return;
    reviewList.replaceChildren(...entries.map((item) => {
      const row = node('div', '', 'attendance-signature-review__item');
      const typeLabel = item.type === 'leave' ? 'Izin' : (item.type === 'present' ? 'Masuk' : '');
      const label = node('span', `${item.member_name || 'Siswa'} | ${displayDate(item.attendance_date)}${typeLabel ? ` | ${typeLabel}` : ''}`);
      row.append(label);
      const removeBtn = node('m-icon-button');
      removeBtn.setAttribute('type', 'button');
      removeBtn.setAttribute('aria-label', `Keluarkan ${item.member_name || 'siswa'} ${displayDate(item.attendance_date)}`);
      removeBtn.setAttribute('icon', '<span class="material-symbols-outlined" aria-hidden="true">close</span>');
      removeBtn.hidden = entries.length <= 1 || busy;
      removeBtn.addEventListener('click', () => {
        if (busy || entries.length <= 1) return;
        entries = entries.filter((entry) => idOf(entry) !== idOf(item));
        saveLabel = `Paraf ${entries.length} tersisa`;
        if (!busy) save.textContent = saveLabel;
        updateSummary();
        renderReviewList();
      });
      row.append(removeBtn);
      return row;
    }));
  };

  updateSummary();
  content.append(summaryText);
  if (reviewList) {
    renderReviewList();
    content.append(reviewList);
  }
  content.append(node('p', 'Periksa catatan kehadiran sebelum membubuhkan tanda tangan. Pengesahan absensi tidak otomatis menyetujui jurnal kegiatan.', 'field-hint'));

  // Canvas with DOM-only guide overlay so exported PNG never includes placeholder ink.
  const pad = node('div', '', 'attendance-signature-pad');
  const canvas = node('canvas', '', 'attendance-signature-canvas');
  canvas.width = 640;
  canvas.height = 240;
  canvas.setAttribute('aria-label', 'Kotak tanda tangan. Gambar menggunakan jari, pena, atau mouse.');
  canvas.setAttribute('role', 'img');
  const guide = node('div', '', 'attendance-signature-guide');
  guide.setAttribute('aria-hidden', 'true');
  guide.append(node('span', 'Goreskan paraf di sini'));
  pad.append(canvas, guide);

  const context = canvas.getContext('2d');
  let strokes = [];
  let activeStroke = null;
  let drawing = false;

  const hasInk = () => strokes.some((stroke) => stroke.length > 1);

  const redrawCanvas = () => {
    context.fillStyle = '#ffffff';
    context.fillRect(0, 0, canvas.width, canvas.height);
    context.strokeStyle = '#162d3a';
    context.lineWidth = 3;
    context.lineCap = 'round';
    context.lineJoin = 'round';
    for (const stroke of strokes) {
      if (stroke.length < 2) continue;
      context.beginPath();
      context.moveTo(stroke[0][0], stroke[0][1]);
      for (let i = 1; i < stroke.length - 1; i++) {
        const midX = (stroke[i][0] + stroke[i + 1][0]) / 2;
        const midY = (stroke[i][1] + stroke[i + 1][1]) / 2;
        context.quadraticCurveTo(stroke[i][0], stroke[i][1], midX, midY);
      }
      const last = stroke[stroke.length - 1];
      context.lineTo(last[0], last[1]);
      context.stroke();
    }
    guide.hidden = hasInk();
    syncToolButtons();
  };

  const resetCanvas = () => {
    strokes = [];
    activeStroke = null;
    redrawCanvas();
  };

  const undo = node('m-button', 'Urungkan');
  undo.setAttribute('type', 'button');
  undo.setAttribute('variant', 'text');
  undo.dataset.signatureUndo = '';
  const clear = node('m-button', 'Hapus coretan');
  clear.setAttribute('type', 'button');
  clear.setAttribute('variant', 'text');
  clear.dataset.signatureClear = '';

  const syncToolButtons = () => {
    const empty = !hasInk();
    undo.disabled = busy || empty;
    clear.disabled = busy || empty;
  };

  resetCanvas();

  const point = (event) => {
    const bounds = canvas.getBoundingClientRect();
    return [(event.clientX - bounds.left) * canvas.width / bounds.width, (event.clientY - bounds.top) * canvas.height / bounds.height];
  };

  canvas.addEventListener('pointerdown', (event) => {
    if (busy || (event.pointerType === 'mouse' && event.button !== 0)) return;
    event.preventDefault();
    drawing = true;
    canvas.setPointerCapture(event.pointerId);
    activeStroke = [point(event)];
    strokes.push(activeStroke);
  });

  canvas.addEventListener('pointermove', (event) => {
    if (!drawing || busy || !activeStroke) return;
    event.preventDefault();
    activeStroke.push(point(event));
    redrawCanvas();
  });

  const end = () => {
    drawing = false;
    if (activeStroke && activeStroke.length < 2) {
      strokes.pop();
    }
    activeStroke = null;
    syncToolButtons();
  };
  canvas.addEventListener('pointerup', end);
  canvas.addEventListener('pointercancel', end);

  undo.addEventListener('click', () => {
    if (busy || !strokes.length) return;
    strokes.pop();
    redrawCanvas();
  });

  clear.addEventListener('click', () => {
    if (!busy) resetCanvas();
  });

  const tools = node('div', '', 'attendance-signature-tools');
  tools.append(undo, clear);

  const acknowledgement = node('m-checkbox', '', 'attendance-confirm');
  acknowledgement.setAttribute('label', batch
    ? 'Saya telah memeriksa absensi yang dapat diparaf dan mengesahkan paraf pada catatan yang masih sah.'
    : 'Saya telah memeriksa dan mengesahkan absensi pada tanggal ini.');
  const checkbox = acknowledgement;

  const error = node('p', '', 'field-error');
  error.setAttribute('role', 'alert');
  error.hidden = true;

  const failedList = node('ul', '', 'attendance-signature-failed');
  failedList.hidden = true;

  content.append(pad, tools, acknowledgement, error, failedList);
  if (batch && initialEntries.length > 1) {
    content.append(node('p', 'Absensi yang berhasil diparaf tidak dapat diparaf ulang; coretan baru diperlukan untuk sisanya.', 'field-hint'));
  }

  const cancel = node('m-button', 'Batal');
  cancel.slot = 'actions';
  cancel.setAttribute('type', 'button');
  cancel.setAttribute('variant', 'text');

  const save = node('m-button', saveLabel);
  save.slot = 'actions';
  save.setAttribute('type', 'button');
  save.setAttribute('variant', 'filled');

  const setBusy = (value) => {
    busy = value;
    cancel.disabled = value;
    save.disabled = value;
    checkbox.disabled = value;
    save.textContent = value ? 'Menyimpan pengesahan...' : saveLabel;
    syncToolButtons();
    if (reviewList) renderReviewList();
  };

  const completeIds = (response) => {
    const signedIds = (response.signed || []).map(idOf);
    for (const id of signedIds) completed.add(id);
    if (signedIds.length) entries = entries.filter((item) => !completed.has(idOf(item)));
    saveLabel = `Paraf ${entries.length} tersisa`;
    updateSummary();
    if (reviewList) renderReviewList();
  };

  cancel.addEventListener('click', () => { if (!busy) dialog.close(); });
  dialog.addEventListener('cancel', (event) => { if (busy) event.preventDefault(); });
  dialog.addEventListener('close', () => dialog.remove(), { once: true });

  save.addEventListener('click', async () => {
    if (busy) return;
    error.hidden = true;
    failedList.hidden = true;
    failedList.replaceChildren();
    if (!hasInk() || !checkbox.checked) {
      error.textContent = !hasInk() ? 'Gambarkan tanda tangan terlebih dahulu.' : 'Centang pernyataan pengesahan terlebih dahulu.';
      error.hidden = false;
      return;
    }
    setBusy(true);
    try {
      const signature = canvas.toDataURL('image/png');
      const response = batch
        ? await attendanceRequest('/api/admin/attendance/sign-batch', {
            method: 'POST',
            body: { entries: JSON.stringify(entries.map((item) => ({ id: item.id, version: item.version }))), signature },
          })
        : await attendanceRequest(`/api/admin/attendance/${entries[0].id}/sign`, {
            method: 'POST',
            body: { version: entries[0].version, signature },
          });
      if (batch && response.failed?.length) {
        const failedItems = response.failed.map((fail) => {
          const item = initialMap.get(String(fail.id));
          return `${item?.member_name || `Siswa #${fail.id}`} | ${displayDate(item?.attendance_date || '')}: ${fail.message || 'Gagal diparaf.'}`;
        });
        failedList.replaceChildren(...failedItems.map((text) => node('li', text)));
        failedList.hidden = false;

        completeIds(response);
        const refreshed = await onSaved(response);
        if (Array.isArray(refreshed)) {
          const previous = new Map(entries.map((item) => [idOf(item), item]));
          const signedIds = new Set((response.signed || []).map(idOf));
          entries = refreshed
            .filter((item) => previous.has(idOf(item)) && !signedIds.has(idOf(item)) && canSignAttendance(item))
            .map((item) => ({ ...previous.get(idOf(item)), ...item }));
          saveLabel = `Paraf ${entries.length} tersisa`;
          updateSummary();
          if (reviewList) renderReviewList();
        }
        if (!entries.length) {
          dialog.close();
          return;
        }
        checkbox.checked = false;
        resetCanvas();
        error.textContent = `${response.message || 'Sebagian absensi gagal ditandatangani.'} Gambarkan tanda tangan baru untuk ${entries.length} absensi tersisa.`;
        error.hidden = false;
        return;
      }
      dialog.close();
      await onSaved(response);
    } catch (failure) {
      error.textContent = failure.message || 'Pengesahan gagal disimpan. Muat ulang catatan lalu coba lagi.';
      error.hidden = false;
    } finally {
      setBusy(false);
    }
  });

  dialog.append(content, cancel, save);
  document.body.append(dialog);
  dialog.show();
}
