import { attendanceRequest, canSignAttendance, displayDate, node } from './attendance.js';

/** A fresh drawing and explicit acknowledgement are required for every record. */
export function openAttendanceSignature(entry, { onSaved = () => {}, onClosedAfterPartial = null } = {}) {
  if (document.querySelector('m-dialog[data-attendance-signature][open]')) return;
  const entries = Array.isArray(entry) ? entry : [entry];
  if (!entries.length || entries.some((item) => !item?.id || !item?.version)) return;
  return openSignatureDialog(entries, onSaved, onClosedAfterPartial);
}

function openSignatureDialog(initialEntries, onSaved, onClosedAfterPartial) {
  const batch = initialEntries.length > 1;
  let entries = [...initialEntries];
  const initialMap = new Map(initialEntries.map((item) => [String(item.id), item]));
  const completed = new Set();
  const idOf = (item) => String(typeof item === 'object' ? item.id : item);
  const typeText = (item) => (item?.type === 'leave' ? 'Izin' : (item?.type === 'present' ? 'Masuk' : ''));

  const dialog = node('m-dialog');
  dialog.setAttribute('headline', batch ? 'Paraf semua absensi' : 'Tanda tangani absensi');
  dialog.setAttribute('divider', '');
  dialog.dataset.attendanceSignature = batch ? 'batch' : '';

  const content = node('div', '', 'dialog-stack');
  const reviewList = batch ? node('div', '', 'attendance-signature-review') : null;
  let summaryBadge = null;
  let metaTitle = null;
  let metaSub = null;

  let saveLabel = batch ? 'Paraf semua' : 'Sahkan dan tanda tangani';
  let busy = false;

  const updateSummary = () => {
    if (batch && summaryBadge) {
      summaryBadge.textContent = `${entries.length} absensi dipilih`;
    } else if (entries[0] && metaTitle && metaSub) {
      const typeLabel = typeText(entries[0]);
      metaTitle.textContent = entries[0].member_name || 'Siswa';
      metaSub.textContent = `${displayDate(entries[0].attendance_date)}${typeLabel ? ` · ${typeLabel}` : ''}`;
    }
  };

  const renderReviewList = () => {
    if (!reviewList) return;
    reviewList.replaceChildren(...entries.map((item) => {
      const row = node('div', '', 'attendance-signature-review__item');
      const textWrap = node('div', '', 'attendance-signature-review__text');
      const nameEl = node('strong', item.member_name || 'Siswa', 'attendance-signature-review__name');
      const typeLabel = typeText(item);
      const metaEl = node('span', `${displayDate(item.attendance_date)}${typeLabel ? ` · ${typeLabel}` : ''}`, 'attendance-signature-review__meta');
      textWrap.append(nameEl, metaEl);
      row.append(textWrap);

      const removeBtn = node('m-icon-button', '', 'attendance-signature-review__remove');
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

  if (batch) {
    const summaryBox = node('div', '', 'attendance-signature-summary');
    summaryBadge = node('span', '', 'attendance-signature-summary__badge');
    const summaryNote = node('p', 'Satu goresan diterapkan per catatan dengan snapshot & audit terpisah. Tidak otomatis menyetujui kegiatan.', 'field-hint');
    summaryBox.append(summaryBadge, summaryNote);
    content.append(summaryBox);
    updateSummary();
    renderReviewList();
    content.append(reviewList);
  } else {
    const metaBox = node('div', '', 'dialog-meta-box');
    const metaLabel = node('span', 'Detail Absensi', 'dialog-section-label');
    metaTitle = node('h3', '', 'dialog-meta-title');
    metaSub = node('p', '', 'dialog-meta-sub');
    const metaHint = node('p', 'Pengesahan absensi tidak otomatis menyetujui jurnal kegiatan.', 'dialog-meta-desc');
    metaBox.append(metaLabel, metaTitle, metaSub, metaHint);
    updateSummary();
    content.append(metaBox);
  }

  // Structured canvas box with DOM-only guide overlay so exported PNG never includes placeholder ink.
  const canvasBox = node('div', '', 'attendance-signature-box');
  const canvasHead = node('div', '', 'attendance-signature-box__head');
  canvasHead.append(node('span', 'Kotak Tanda Tangan', 'dialog-section-label'));
  const tools = node('div', '', 'attendance-signature-tools');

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

  const hasInk = () => {
    let length = 0;
    for (const stroke of strokes) {
      for (let i = 1; i < stroke.length; i++) {
        length += Math.hypot(stroke[i][0] - stroke[i - 1][0], stroke[i][1] - stroke[i - 1][1]);
        if (length >= 18) return true;
      }
    }
    return false;
  };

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
    pad.classList.add('is-drawing');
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
    pad.classList.remove('is-drawing');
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

  tools.append(undo, clear);
  canvasHead.append(tools);
  canvasBox.append(canvasHead, pad);

  const ackBox = node('div', '', 'attendance-signature-ack');
  const acknowledgement = node('m-checkbox', '', 'attendance-confirm');
  acknowledgement.setAttribute('label', batch
    ? 'Saya telah memeriksa absensi yang dapat diparaf dan mengesahkan paraf pada catatan yang masih sah.'
    : 'Saya telah memeriksa dan mengesahkan absensi pada tanggal ini.');
  const checkbox = acknowledgement;
  ackBox.append(acknowledgement);

  const error = node('p', '', 'field-error');
  error.setAttribute('role', 'alert');
  error.hidden = true;

  const failedList = node('ul', '', 'attendance-signature-failed');
  failedList.hidden = true;

  const progress = node('m-progress', '', 'form-loading-bar');
  progress.setAttribute('indeterminate', '');
  progress.setAttribute('aria-label', 'Menyimpan pengesahan');
  progress.hidden = true;

  content.append(canvasBox, ackBox, error, failedList);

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
    if (value) {
      progress.hidden = false;
      if (!progress.isConnected) content.append(progress);
    } else {
      progress.hidden = true;
      progress.remove();
    }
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
          if (onClosedAfterPartial) await onClosedAfterPartial(response);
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
