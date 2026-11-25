function initDialogCloser(dialog) {
  dialog.querySelectorAll('[data-close-dialog]').forEach((btn) => {
    btn.addEventListener('click', () => {
      if (typeof dialog.close === 'function') dialog.close();
      else dialog.removeAttribute('open');
    });
  });
}

function syncReturnQuery(form) {
  const input = form.querySelector('input[name="return_query"]');
  if (input) {
    input.value = window.location.search.replace(/^\?/, '');
  }
}

export function initDeleteDialog() {
  const dialog = document.getElementById('delete-dialog');
  const form = document.getElementById('delete-form');
  const titleEl = document.getElementById('delete-task-title');
  if (!dialog || !form || !titleEl) return;

  initDialogCloser(dialog);

  document.addEventListener('click', (event) => {
    const btn = event.target.closest('[data-open-delete]');
    if (!btn) return;
    const action = btn.getAttribute('data-action') ?? '';
    const title = btn.getAttribute('data-title') ?? 'tugas ini';
    form.setAttribute('action', action);
    syncReturnQuery(form);
    titleEl.textContent = title;
    dialog.show();
  });
}

export function initFilterDialog() {
  const dialog = document.getElementById('filter-dialog');
  const openBtn = document.getElementById('open-filter-dialog');
  const form = document.getElementById('filter-form');
  if (!dialog || !openBtn || !form) return;

  initDialogCloser(dialog);

  openBtn.addEventListener('click', () => {
    dialog.show();
  });

  const memberSelect = form.querySelector('m-select[data-member-select]');
  const memberFallback = form.querySelector('input[data-sync-for="user_id"]');
  if (memberSelect && memberFallback) {
    const syncMember = (val) => {
      memberFallback.value = val ?? memberSelect.value ?? '';
    };
    memberSelect.addEventListener('change', (event) => {
      syncMember(event.detail?.value);
    });
    form.addEventListener('submit', () => {
      syncMember();
    });
  }
}

export function initVerifyDialog() {
  const dialog = document.getElementById('verify-dialog');
  const form = document.getElementById('verify-form');
  if (!dialog || !form) return;

  initDialogCloser(dialog);

  const titleEl = document.getElementById('verify-task-title');
  const memberEl = document.getElementById('verify-task-member');
  const dateEl = document.getElementById('verify-task-date');
  const descEl = document.getElementById('verify-task-desc');

  const attachmentWrap = document.getElementById('verify-attachment-wrap');
  const imageFrame = document.getElementById('verify-image-frame');
  const imageEl = document.getElementById('verify-image-preview');
  const imageErrorEl = document.getElementById('verify-image-error');
  const fileLink = document.getElementById('verify-file-link');
  const fileLabel = document.getElementById('verify-file-label');

  const statusRadios = form.querySelector('m-radios[name="status"]');
  const noteField = form.querySelector('m-text-field[name="admin_note"]');
  const clientError = document.getElementById('verify-client-error');
  const clientErrorText = document.getElementById('verify-client-error-text');

  if (imageEl && imageErrorEl) {
    imageEl.addEventListener('error', () => {
      imageEl.hidden = true;
      imageErrorEl.hidden = false;
    });
  }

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

  if (statusRadios) {
    statusRadios.addEventListener('change', () => {
      if (clientError) clientError.hidden = true;
      if (clientErrorText) clientErrorText.textContent = '';
      syncNoteRequirement();
    });
  }

  form.addEventListener('submit', (event) => {
    const selectedStatus = statusRadios?.value ?? 'approved';
    const noteText = String(noteField?.value ?? '').trim();
    if (selectedStatus === 'revision' && noteText === '') {
      event.preventDefault();
      if (clientError && clientErrorText) {
        clientErrorText.textContent = 'Catatan wajib diisi ketika memilih status Revisi.';
        clientError.hidden = false;
        clientError.scrollIntoView({ block: 'nearest' });
      }
      noteField?.setAttribute('error', '');
      return;
    }
    noteField?.removeAttribute('error');
    if (clientError) clientError.hidden = true;
    if (clientErrorText) clientErrorText.textContent = '';
  });

  document.addEventListener('click', (event) => {
    const btn = event.target.closest('[data-open-verify]');
    if (!btn) return;
    const action = btn.getAttribute('data-action') ?? '';
    const title = btn.getAttribute('data-title') ?? '';
    const member = btn.getAttribute('data-member') ?? '';
    const completed = btn.getAttribute('data-completed') ?? '';
    const desc = btn.getAttribute('data-desc') ?? '';
    const currentStatus = btn.getAttribute('data-status') ?? 'pending';
    const note = btn.getAttribute('data-note') ?? '';
    const fileUrl = btn.getAttribute('data-file-url') ?? '';
    const fileName = btn.getAttribute('data-file-name') ?? '';
    const fileMime = btn.getAttribute('data-file-mime') ?? '';

    form.setAttribute('action', action);
    syncReturnQuery(form);
    if (titleEl) titleEl.textContent = title;
    if (memberEl) memberEl.textContent = member;
    if (dateEl) dateEl.textContent = completed;
    if (descEl) descEl.textContent = desc;

    if (attachmentWrap && imageFrame && imageEl && imageErrorEl && fileLink && fileLabel) {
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
    }

    if (statusRadios) {
      statusRadios.value = currentStatus === 'revision' ? 'revision' : 'approved';
    }
    if (noteField) {
      noteField.value = note;
      noteField.removeAttribute('error');
    }
    if (clientError) clientError.hidden = true;
    if (clientErrorText) clientErrorText.textContent = '';
    syncNoteRequirement();
    dialog.show();
  });
}
