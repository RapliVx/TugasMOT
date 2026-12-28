import { apiRequest } from '../core/api.js';
import { node } from './attendance.js';

export function openVisitSignatureCanvas({
  headline = 'Tanda tangani kunjungan',
  metaTitle = '',
  metaSub = '',
  metaHint = 'Tanda tangan terikat pada versi dokumen kunjungan ini.',
  acknowledgementLabel = 'Saya telah memeriksa isi laporan kunjungan ini dan menyetujuinya.',
  submitLabel = 'Sahkan dan tanda tangani',
  includeFeedback = false,
  onSubmit,
} = {}) {
  if (document.querySelector('m-dialog[data-visit-signature][open]')) return;

  const dialog = node('m-dialog');
  dialog.setAttribute('headline', headline);
  dialog.setAttribute('divider', '');
  dialog.dataset.visitSignature = '1';

  const content = node('div', '', 'dialog-stack');

  const metaBox = node('div', '', 'dialog-meta-box');
  metaBox.append(
    node('span', 'Detail Kunjungan', 'dialog-section-label'),
    node('h3', metaTitle || 'Kunjungan PKL', 'dialog-meta-title'),
    node('p', metaSub, 'dialog-meta-sub'),
    node('p', metaHint, 'dialog-meta-desc')
  );
  content.append(metaBox);

  let feedbackField = null;
  if (includeFeedback) {
    feedbackField = node('m-text-field');
    feedbackField.setAttribute('variant', 'outlined');
    feedbackField.setAttribute('type', 'multiline');
    feedbackField.setAttribute('name', 'supervisor_feedback');
    feedbackField.setAttribute('label', 'Tanggapan Pembimbing PKL (Opsional)');
    feedbackField.setAttribute('maxlength', '2000');
    feedbackField.setAttribute('supporting-text', 'Opsional. Tambahkan catatan atau masukan jika diperlukan.');
    content.append(feedbackField);
  }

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
  guide.append(node('span', 'Goreskan tanda tangan di sini'));
  pad.append(canvas, guide);

  const context = canvas.getContext('2d');
  let strokes = [];
  let activeStroke = null;
  let drawing = false;
  let busy = false;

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
  resetCanvas();

  const point = (event) => {
    const bounds = canvas.getBoundingClientRect();
    return [
      (event.clientX - bounds.left) * canvas.width / bounds.width,
      (event.clientY - bounds.top) * canvas.height / bounds.height,
    ];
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
  const checkbox = node('m-checkbox', '', 'attendance-confirm');
  checkbox.setAttribute('label', acknowledgementLabel);
  ackBox.append(checkbox);

  const error = node('p', '', 'field-error');
  error.setAttribute('role', 'alert');
  error.hidden = true;

  const progress = node('m-progress', '', 'form-loading-bar');
  progress.setAttribute('indeterminate', '');
  progress.setAttribute('aria-label', 'Menyimpan tanda tangan');
  progress.hidden = true;

  content.append(canvasBox, ackBox, error);

  const cancel = node('m-button', 'Batal');
  cancel.slot = 'actions';
  cancel.setAttribute('type', 'button');
  cancel.setAttribute('variant', 'text');

  const save = node('m-button', submitLabel);
  save.slot = 'actions';
  save.setAttribute('type', 'button');
  save.setAttribute('variant', 'filled');

  const setBusy = (value) => {
    busy = value;
    cancel.disabled = value;
    save.disabled = value;
    checkbox.disabled = value;
    if (feedbackField) feedbackField.disabled = value;
    if (value) {
      progress.hidden = false;
      if (!progress.isConnected) content.append(progress);
    } else {
      progress.hidden = true;
      progress.remove();
    }
    save.textContent = value ? 'Menyimpan...' : submitLabel;
    syncToolButtons();
  };

  cancel.addEventListener('click', () => { if (!busy) dialog.close(); });
  dialog.addEventListener('cancel', (event) => { if (busy) event.preventDefault(); });
  dialog.addEventListener('close', () => dialog.remove(), { once: true });

  save.addEventListener('click', async () => {
    if (busy) return;
    error.hidden = true;
    error.textContent = '';
    if (!hasInk() || !checkbox.checked) {
      error.textContent = !hasInk()
        ? 'Gambarkan tanda tangan terlebih dahulu.'
        : 'Centang pernyataan pengesahan terlebih dahulu.';
      error.hidden = false;
      return;
    }
    const signature = canvas.toDataURL('image/png');
    const feedback = feedbackField ? String(feedbackField.value || '').trim() : '';
    setBusy(true);
    try {
      await onSubmit({ signature, supervisor_feedback: feedback });
      dialog.close();
    } catch (failure) {
      error.textContent = failure.message || 'Gagal menyimpan tanda tangan.';
      error.hidden = false;
    } finally {
      setBusy(false);
    }
  });

  dialog.append(content, cancel, save);
  document.body.append(dialog);
  dialog.show();
}

export function openVisitRevisionDialog(visit, { onSaved = () => {} } = {}) {
  if (document.querySelector('m-dialog[data-visit-revision][open]')) return;

  const dialog = node('m-dialog');
  dialog.setAttribute('headline', 'Minta Revisi Kunjungan');
  dialog.setAttribute('divider', '');
  dialog.dataset.visitRevision = '1';

  const content = node('div', '', 'dialog-stack');
  const metaBox = node('div', '', 'dialog-meta-box');
  metaBox.append(
    node('span', 'Dokumen Kunjungan', 'dialog-section-label'),
    node('h3', visit.location || `Kunjungan #${visit.id}`, 'dialog-meta-title'),
    node('p', `${visit.visit_date} | Guru: ${visit.teacher_name || ''}`, 'dialog-meta-sub'),
    node('p', 'Meminta revisi akan menonaktifkan tanda tangan guru pada versi ini hingga laporan diperbaiki dan ditandatangani ulang.', 'dialog-meta-desc')
  );

  const noteField = node('m-text-field');
  noteField.setAttribute('variant', 'outlined');
  noteField.setAttribute('type', 'multiline');
  noteField.setAttribute('name', 'supervisor_feedback');
  noteField.setAttribute('label', 'Catatan Revisi');
  noteField.setAttribute('maxlength', '2000');
  noteField.setAttribute('supporting-text', 'Wajib diisi agar guru memahami bagian yang perlu diperbaiki.');
  noteField.required = true;

  const error = node('p', '', 'field-error');
  error.setAttribute('role', 'alert');
  error.hidden = true;

  const progress = node('m-progress', '', 'form-loading-bar');
  progress.setAttribute('indeterminate', '');
  progress.setAttribute('aria-label', 'Mengirim permintaan revisi');
  progress.hidden = true;

  content.append(metaBox, noteField, error);

  const cancel = node('m-button', 'Batal');
  cancel.slot = 'actions';
  cancel.setAttribute('type', 'button');
  cancel.setAttribute('variant', 'text');

  const submit = node('m-button', 'Kirim Permintaan Revisi');
  submit.slot = 'actions';
  submit.setAttribute('type', 'button');
  submit.setAttribute('variant', 'filled');

  let busy = false;
  noteField.addEventListener('input', () => {
    noteField.removeAttribute('error');
    error.hidden = true;
  });

  const setBusy = (value) => {
    busy = value;
    cancel.disabled = value;
    submit.disabled = value;
    noteField.disabled = value;
    progress.hidden = !value;
    if (value && !progress.isConnected) content.append(progress);
    if (!value) progress.remove();
    submit.textContent = value ? 'Mengirim...' : 'Kirim Permintaan Revisi';
  };

  cancel.addEventListener('click', () => { if (!busy) dialog.close(); });
  dialog.addEventListener('cancel', (event) => { if (busy) event.preventDefault(); });
  dialog.addEventListener('close', () => dialog.remove(), { once: true });

  submit.addEventListener('click', async () => {
    if (busy) return;
    const text = String(noteField.value || '').trim();
    if (!text) {
      noteField.setAttribute('error', '');
      error.textContent = 'Catatan revisi wajib diisi.';
      error.hidden = false;
      return;
    }
    setBusy(true);
    try {
      const result = await apiRequest(`/api/visits/${visit.id}/revision`, {
        method: 'POST',
        noCache: true,
        skipDedup: true,
        body: { version: visit.version, supervisor_feedback: text },
      });
      dialog.close();
      await onSaved(result);
    } catch (failure) {
      error.textContent = failure.message || 'Gagal mengirim permintaan revisi.';
      error.hidden = false;
    } finally {
      setBusy(false);
    }
  });

  dialog.append(content, cancel, submit);
  document.body.append(dialog);
  dialog.show();
}
