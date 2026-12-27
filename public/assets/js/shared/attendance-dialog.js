import { setFlash } from '../core/state.js';
import { flushFlashMessages } from './shell.js';
import { setFormLoading } from './dialogs.js';
import { attendanceLabel, attendanceRequest, displayDate, node } from './attendance.js';

export function setupAttendanceEditor(panel, { getData, onSaved, onConflict, onSendingChange }) {
  const dialog = panel.querySelector('[data-attendance-editor]');
  const form = dialog.querySelector('form');
  const close = dialog.querySelector('[data-editor-close]');
  const submit = dialog.querySelector('[data-submit-form="attendance-editor-form"]');
  const errorBox = dialog.querySelector('[data-editor-error]');
  const errorText = dialog.querySelector('[data-editor-error-text]');
  const status = form.querySelector('m-radios[name="status"]');
  const reason = form.querySelector('m-text-field[name="reason"]');
  const note = form.querySelector('m-text-field[name="admin_note"]');
  let editing = null;
  let sending = false;

  const clearError = () => {
    errorBox.hidden = true;
    errorText.textContent = '';
    reason.removeAttribute('error');
    note.removeAttribute('error');
  };
  const showError = (message, field = null) => {
    errorText.textContent = message;
    errorBox.hidden = false;
    field?.setAttribute('error', '');
    errorBox.scrollIntoView({ block: 'nearest' });
  };
  const syncFields = () => {
    const present = form.elements.type.value === 'present';
    dialog.querySelector('[data-editor-time]').hidden = !present;
    form.elements.check_in_at.required = present;
    form.elements.check_in_at.disabled = !present;
    dialog.querySelector('[data-editor-reason]').hidden = present;
    reason.disabled = present;
    reason.required = !present;
    status.querySelector('m-radio[value="rejected"]').toggleAttribute('disabled', present);
    if (present && status.value === 'rejected') status.value = 'pending';
    note.required = Boolean(editing) || status.value === 'rejected';
    note.setAttribute('supporting-text', note.required
      ? 'Wajib diisi dengan alasan koreksi atau penolakan yang baru, maksimal 2000 karakter.'
      : 'Opsional untuk catatan baru. Keputusan berlaku untuk seluruh isian yang disimpan.');
  };
  form.elements.type.addEventListener('change', () => { clearError(); syncFields(); });
  status.addEventListener('change', () => { clearError(); syncFields(); });
  reason.addEventListener('input', clearError);
  note.addEventListener('input', clearError);
  close.addEventListener('click', () => { if (!sending) dialog.close(); });
  dialog.addEventListener('cancel', (event) => { if (sending) event.preventDefault(); });

  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (sending) return;
    clearError();
    const reasonText = String(reason.value || '').trim();
    const noteText = String(note.value || '').trim();
    if (reason.required && !reasonText) {
      showError('Alasan wajib diisi ketika memilih jenis Izin.', reason);
      return;
    }
    if (note.required && !noteText) {
      showError('Catatan baru wajib diisi untuk setiap koreksi atau penolakan absensi.', note);
      return;
    }
    if (!form.reportValidity()) return;
    const body = Object.fromEntries(new FormData(form));
    body.status = status.value;
    body.reason = reason.disabled ? '' : reasonText;
    body.admin_note = noteText;
    if (editing) body.version = editing.version;
    sending = true;
    onSendingChange(true);
    close.disabled = true;
    submit.disabled = true;
    setFormLoading(form, true);
    try {
      const result = await attendanceRequest(`/api/admin/attendance${editing ? `/${editing.id}` : ''}`, { method: 'POST', body });
      dialog.close();
      setFlash('success', result.message || 'Absensi berhasil disimpan.');
      await flushFlashMessages();
      await onSaved();
    } catch (error) {
      if (error.status === 409) {
        // A stale snapshot must be reopened from refreshed data, never silently retried.
        dialog.close();
        await onConflict(error.message);
      } else {
        showError(error.message || 'Gagal menyimpan absensi.');
      }
    } finally {
      sending = false;
      onSendingChange(false);
      close.disabled = false;
      submit.disabled = false;
      setFormLoading(form, false);
    }
  });

  return (entry = {}, decision = null) => {
    const data = getData();
    if (!data || sending) return;
    editing = entry.id ? { ...entry } : null;
    form.reset();
    clearError();
    setFormLoading(form, false);
    dialog.setAttribute('headline', editing ? 'Koreksi Absensi' : 'Tambah Absensi');
    dialog.querySelector('[data-editor-member-wrap]').hidden = !editing;
    dialog.querySelector('[data-editor-member]').textContent = entry.member_name || '';
    dialog.querySelector('[data-editor-summary]').textContent = editing
      ? `${displayDate(entry.attendance_date)} | ${attendanceLabel(entry.type, entry.status)}` : '';
    const description = dialog.querySelector('[data-editor-description]');
    description.textContent = entry.type === 'leave' ? `Alasan: ${entry.reason || ''}` : `Waktu masuk: ${displayDate(entry.check_in_at)}`;
    description.hidden = !editing;
    const previousNote = dialog.querySelector('[data-editor-previous-note]');
    previousNote.textContent = entry.admin_note ? `Catatan Pembimbing Sebelumnya: ${entry.admin_note}` : '';
    previousNote.hidden = !entry.admin_note;
    const signatureWarning = dialog.querySelector('[data-editor-signature-warning]');
    if (signatureWarning) signatureWarning.hidden = !(editing && entry.signature_valid);
    dialog.querySelector('[data-editor-user]').hidden = Boolean(editing);
    const members = form.elements.user_id;
    members.disabled = Boolean(editing);
    members.replaceChildren(...data.members.filter((member) => Number(member.is_active)).map((member) => {
      const option = node('option', member.name);
      option.value = member.id;
      return option;
    }));
    if (entry.user_id) members.value = entry.user_id;
    form.elements.attendance_date.value = entry.attendance_date || data.server_date;
    form.elements.attendance_date.max = data.server_date;
    form.elements.type.value = entry.type || 'present';
    status.value = decision || entry.status || 'pending';
    const date = form.elements.attendance_date.value;
    form.elements.check_in_at.value = entry.check_in_at?.replace(' ', 'T')
      || (date === data.server_date ? data.server_now.replace(' ', 'T') : `${date}T08:00:00`);
    reason.value = entry.reason || '';
    // Show the previous note in the summary; it is not a new correction explanation.
    note.value = '';
    syncFields();
    dialog.show();
  };
}
