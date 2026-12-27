import { apiRequest } from '../core/api.js';
import { setFlash } from '../core/state.js';
import { setupAdvancedFilterDialog } from './filters.js';
import { flushFlashMessages } from './shell.js';

function bindDialogCloser(dialog) {
  dialog.querySelectorAll('[data-close-dialog]').forEach((btn) => {
    btn.addEventListener('click', () => {
      if (typeof dialog.close === 'function') dialog.close();
      else dialog.removeAttribute('open');
    });
  });
}

export function initExternalSubmitButtons(root = document) {
  root.querySelectorAll('[data-submit-form]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const formId = btn.getAttribute('data-submit-form');
      const form = formId ? (root.querySelector(`#${CSS.escape(formId)}`) || document.getElementById(formId)) : null;
      if (!form) return;
      if (typeof form.requestSubmit === 'function') {
        form.requestSubmit();
      } else {
        form.dispatchEvent(new Event('submit', { cancelable: true, bubbles: true }));
      }
    });
  });
}

export function setFormLoading(form, isLoading) {
  const bar = form.querySelector('.form-loading-bar');
  const statusText = form.querySelector('.form-loading-status');
  if (bar) bar.hidden = !isLoading;
  if (statusText) statusText.hidden = !isLoading;
}

export function setupDeleteDialog(dialogEl, onDeleted) {
  const dialog = dialogEl.querySelector('#delete-dialog');
  const form = dialogEl.querySelector('#delete-form');
  const titleEl = dialogEl.querySelector('#delete-task-title');
  if (!dialog || !form || !titleEl) return;

  bindDialogCloser(dialog);
  initExternalSubmitButtons(dialog);

  let currentAction = '';
  let busy = false;
  const submitBtn = dialog.querySelector('[data-submit-form]');

  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (!currentAction || busy) return;

    busy = true;
    if (submitBtn) submitBtn.disabled = true;
    setFormLoading(form, true);
    try {
      const res = await apiRequest(currentAction, { method: 'POST' });
      dialog.close?.();
      setFlash('success', res.message || 'Tugas berhasil dihapus.');
      await flushFlashMessages();
      await onDeleted();
    } catch (err) {
      dialog.close?.();
      setFlash('error', err.message || 'Gagal menghapus tugas.');
      await flushFlashMessages();
    } finally {
      busy = false;
      if (submitBtn) submitBtn.disabled = false;
      setFormLoading(form, false);
    }
  });

  return (btn) => {
    currentAction = btn.getAttribute('data-action') || '';
    titleEl.textContent = btn.getAttribute('data-title') || 'tugas ini';
    setFormLoading(form, false);
    dialog.show();
  };
}

export function setupFilterDialog(dialogEl, { members, filters, onApply, onReset }) {
  const open = setupAdvancedFilterDialog(dialogEl, {
    fields: { member: true, dateRange: true, month: false },
    onApply,
    onReset,
  });
  if (!open) return null;
  return (nextFilters = filters, nextMembers = members) => {
    open(nextFilters, { members: Array.isArray(nextMembers) ? nextMembers : members });
  };
}

export function setupVerifyDialog(dialogEl, onVerified) {
  const dialog = dialogEl.querySelector('#verify-dialog');
  const form = dialogEl.querySelector('#verify-form');
  if (!dialog || !form) return;

  bindDialogCloser(dialog);
  initExternalSubmitButtons(dialog);

  const titleEl = dialogEl.querySelector('#verify-task-title');
  const memberEl = dialogEl.querySelector('#verify-task-member');
  const dateEl = dialogEl.querySelector('#verify-task-date');
  const descEl = dialogEl.querySelector('#verify-task-desc');

  const attachmentWrap = dialogEl.querySelector('#verify-attachment-wrap');
  const imageFrame = dialogEl.querySelector('#verify-image-frame');
  const imageEl = dialogEl.querySelector('#verify-image-preview');
  const imageErrorEl = dialogEl.querySelector('#verify-image-error');
  const fileLink = dialogEl.querySelector('#verify-file-link');
  const fileLabel = dialogEl.querySelector('#verify-file-label');

  const statusRadios = form.querySelector('m-radios[name="status"]');
  const noteField = form.querySelector('m-text-field[name="admin_note"]');
  const clientError = dialogEl.querySelector('#verify-client-error');
  const clientErrorText = dialogEl.querySelector('#verify-client-error-text');

  let currentAction = '';
  let busy = false;
  const submitBtn = dialog.querySelector('[data-submit-form]');

  imageEl?.addEventListener('error', () => {
    imageEl.hidden = true;
    imageErrorEl.hidden = false;
  });

  const syncNoteRequirement = () => {
    const isRevision = statusRadios?.value === 'revision';
    if (noteField) {
      noteField.toggleAttribute('required', isRevision);
      noteField.setAttribute(
        'supporting-text',
        isRevision ? 'Wajib diisi saat meminta revisi.' : 'Opsional untuk tugas disetujui.'
      );
    }
  };

  statusRadios?.addEventListener('change', () => {
    clientError.hidden = true;
    clientErrorText.textContent = '';
    syncNoteRequirement();
  });

  const getNoteValue = () => {
    const inner = noteField?.shadowRoot?.querySelector('textarea, input');
    return String(inner?.value ?? noteField?.value ?? '').trim();
  };

  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (!currentAction || busy) return;

    const selectedStatus = statusRadios?.value ?? 'approved';
    const noteText = getNoteValue();
    if (selectedStatus === 'revision' && noteText === '') {
      clientErrorText.textContent = 'Catatan wajib diisi ketika memilih status Revisi.';
      clientError.hidden = false;
      clientError.scrollIntoView({ block: 'nearest' });
      noteField?.setAttribute('error', '');
      return;
    }

    noteField?.removeAttribute('error');
    clientError.hidden = true;
    clientErrorText.textContent = '';
    busy = true;
    if (submitBtn) submitBtn.disabled = true;
    setFormLoading(form, true);

    try {
      const res = await apiRequest(currentAction, {
        method: 'POST',
        body: { status: selectedStatus, admin_note: noteText },
      });
      dialog.close?.();
      setFlash('success', res.message || 'Verifikasi berhasil disimpan.');
      await flushFlashMessages();
      await onVerified();
    } catch (err) {
      clientErrorText.textContent = err.message || 'Gagal menyimpan verifikasi.';
      clientError.hidden = false;
    } finally {
      busy = false;
      if (submitBtn) submitBtn.disabled = false;
      setFormLoading(form, false);
    }
  });

  return (btn) => {
    currentAction = btn.getAttribute('data-action') || '';
    const title = btn.getAttribute('data-title') || '';
    const fileUrl = btn.getAttribute('data-file-url') || '';
    const fileName = btn.getAttribute('data-file-name') || '';
    const fileMime = btn.getAttribute('data-file-mime') || '';
    const currentStatus = btn.getAttribute('data-status') || 'pending';

    titleEl.textContent = title;
    memberEl.textContent = btn.getAttribute('data-member') || '';
    dateEl.textContent = btn.getAttribute('data-completed') || '';
    descEl.textContent = btn.getAttribute('data-desc') || '';

    if (fileUrl) {
      attachmentWrap.hidden = false;
      fileLink.setAttribute('href', fileUrl);
      fileLabel.textContent = fileName || 'Buka lampiran';
      const isImage = fileMime.startsWith('image/');
      imageFrame.hidden = !isImage;
      imageErrorEl.hidden = true;
      if (isImage) {
        imageEl.hidden = false;
        imageEl.setAttribute('alt', `Lampiran tugas ${title}`);
        imageEl.setAttribute('src', fileUrl);
      } else {
        imageEl.hidden = true;
        imageEl.removeAttribute('src');
      }
    } else {
      attachmentWrap.hidden = true;
      imageFrame.hidden = true;
      imageEl.hidden = true;
      imageEl.removeAttribute('src');
    }

    if (statusRadios) {
      statusRadios.value = currentStatus === 'revision' ? 'revision' : 'approved';
    }
    if (noteField) {
      const noteValue = btn.getAttribute('data-note') || '';
      noteField.value = noteValue;
      const inner = noteField.shadowRoot?.querySelector('textarea, input');
      if (inner) inner.value = noteValue;
      noteField.removeAttribute('error');
    }
    clientError.hidden = true;
    clientErrorText.textContent = '';
    setFormLoading(form, false);
    syncNoteRequirement();
    dialog.show();
  };
}
