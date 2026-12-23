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
  const completed = new Set();
  const dialog = node('m-dialog');
  dialog.setAttribute('headline', batch ? 'Paraf absensi terpilih' : 'Tanda tangani absensi');
  dialog.setAttribute('divider', '');
  dialog.dataset.attendanceSignature = batch ? 'batch' : '';
  const content = node('div', '', 'dialog-stack');
  const renderBatchList = (list, items) => {
    list.replaceChildren();
    items.slice(0, 8).forEach((item) => list.append(node('li', `${item.member_name || 'Siswa'} | ${displayDate(item.attendance_date)}`)));
    if (items.length > 8) list.append(node('li', `dan ${items.length - 8} catatan lain`));
  };
  let batchList = null;
  if (batch) {
    content.append(node('p', `${initialEntries.length} absensi terpilih. Satu tanda tangan diterapkan sebagai paraf pada tiap catatan yang masih sah; setiap catatan tetap menyimpan snapshot dan riwayat sendiri.`));
    batchList = node('ul', '', 'attendance-signature-list');
    content.append(batchList);
    renderBatchList(batchList, entries);
  } else {
    content.append(node('p', `${entries[0].member_name || 'Siswa'} | ${displayDate(entries[0].attendance_date)}`));
  }
  content.append(node('p', 'Periksa catatan kehadiran sebelum membubuhkan tanda tangan. Pengesahan absensi tidak otomatis menyetujui jurnal kegiatan.', 'field-hint'));
  const canvas = node('canvas', '', 'attendance-signature-canvas');
  canvas.width = 640;
  canvas.height = 240;
  canvas.setAttribute('aria-label', 'Kotak tanda tangan. Gambar menggunakan jari, pena, atau mouse.');
  canvas.setAttribute('role', 'img');
  const context = canvas.getContext('2d');
  const resetCanvas = () => {
    context.fillStyle = '#ffffff';
    context.fillRect(0, 0, canvas.width, canvas.height);
    context.strokeStyle = '#162d3a';
    context.lineWidth = 3;
    context.lineCap = 'round';
    context.lineJoin = 'round';
  };
  resetCanvas();
  let drawing = false;
  let ink = false;
  let busy = false;
  const point = event => {
    const bounds = canvas.getBoundingClientRect();
    return [(event.clientX - bounds.left) * canvas.width / bounds.width, (event.clientY - bounds.top) * canvas.height / bounds.height];
  };
  canvas.addEventListener('pointerdown', event => {
    if (busy || (event.pointerType === 'mouse' && event.button !== 0)) return;
    event.preventDefault();
    drawing = true;
    canvas.setPointerCapture(event.pointerId);
    context.beginPath();
    context.moveTo(...point(event));
  });
  canvas.addEventListener('pointermove', event => {
    if (!drawing || busy) return;
    event.preventDefault();
    context.lineTo(...point(event));
    context.stroke();
    ink = true;
  });
  const end = () => { drawing = false; };
  canvas.addEventListener('pointerup', end);
  canvas.addEventListener('pointercancel', end);
  const clear = node('m-button', 'Hapus coretan');
  clear.setAttribute('type', 'button');
  clear.setAttribute('variant', 'text');
  clear.addEventListener('click', () => { if (!busy) { resetCanvas(); ink = false; } });
  const acknowledgement = node('label', '', 'attendance-confirm');
  const checkbox = node('input');
  checkbox.type = 'checkbox';
  acknowledgement.append(checkbox, node('span', batch ? 'Saya telah memeriksa absensi terpilih dan mengesahkan paraf pada catatan yang masih sah.' : 'Saya telah memeriksa dan mengesahkan absensi pada tanggal ini.'));
  const error = node('p', '', 'field-error');
  error.setAttribute('role', 'alert');
  error.hidden = true;
  content.append(canvas, clear, acknowledgement, error);
  if (batch && initialEntries.length > 1) {
    content.append(node('p', `${initialEntries.length} absensi dalam pilihan. Absensi yang berhasil diparaf tidak dapat diparaf ulang; coretan baru diperlukan untuk sisanya.`, 'field-hint'));
  }
  const cancel = node('m-button', 'Batal');
  cancel.slot = 'actions';
  cancel.setAttribute('type', 'button');
  cancel.setAttribute('variant', 'text');
  let saveLabel = batch ? 'Paraf terpilih' : 'Sahkan dan tanda tangani';
  const save = node('m-button', saveLabel);
  save.slot = 'actions';
  save.setAttribute('type', 'button');
  save.setAttribute('variant', 'filled');
  const setBusy = value => {
    busy = value;
    cancel.disabled = value;
    clear.disabled = value;
    save.disabled = value;
    checkbox.disabled = value;
    save.textContent = value ? 'Menyimpan pengesahan...' : saveLabel;
  };
  const completeIds = response => {
    if (!response.signed?.length) return;
    const signedIds = response.signed.map((item) => typeof item === 'object' ? item.id : item);
    for (const id of signedIds) completed.add(id);
    entries = entries.filter((item) => !completed.has(item.id));
    saveLabel = `Paraf ${entries.length} tersisa`;
    if (batchList) renderBatchList(batchList, entries);
  };
  cancel.addEventListener('click', () => { if (!busy) dialog.close(); });
  dialog.addEventListener('cancel', event => { if (busy) event.preventDefault(); });
  dialog.addEventListener('close', () => dialog.remove(), { once: true });
  save.addEventListener('click', async () => {
    if (busy) return;
    error.hidden = true;
    if (!ink || !checkbox.checked) {
      error.textContent = !ink ? 'Gambarkan tanda tangan terlebih dahulu.' : 'Centang pernyataan pengesahan terlebih dahulu.';
      error.hidden = false;
      return;
    }
    setBusy(true);
    try {
      const signature = canvas.toDataURL('image/png');
      const response = batch
        ? await attendanceRequest('/api/admin/attendance/sign-batch', {
            method: 'POST', body: { entries: JSON.stringify(entries.map((item) => ({ id: item.id, version: item.version }))), signature },
          })
        : await attendanceRequest(`/api/admin/attendance/${entries[0].id}/sign`, {
            method: 'POST', body: { version: entries[0].version, signature },
          });
      if (batch && response.failed?.length) {
        completeIds(response);
        const refreshed = await onSaved(response);
        if (Array.isArray(refreshed)) {
          const previous = new Map(entries.map((item) => [item.id, item]));
          const signedIds = new Set((response.signed || []).map((item) => typeof item === 'object' ? item.id : item));
          entries = refreshed
            .filter((item) => previous.has(item.id) && !signedIds.has(item.id) && canSignAttendance(item))
            .map((item) => ({ ...previous.get(item.id), ...item }));
          saveLabel = `Paraf ${entries.length} tersisa`;
          if (batchList) renderBatchList(batchList, entries);
        }
        if (!entries.length) {
          dialog.close();
          return;
        }
        checkbox.checked = false;
        resetCanvas();
        ink = false;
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
