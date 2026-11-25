export function initFabNavigation() {
  document.querySelectorAll('[data-nav-href]').forEach((el) => {
    el.addEventListener('click', () => {
      const href = el.getAttribute('data-nav-href');
      if (href) window.location.assign(href);
    });
  });
}

export function initTaskForm() {
  const form = document.getElementById('task-form');
  if (!form) return;

  const titleField = form.querySelector('m-text-field[name="title"]');
  const descField = form.querySelector('m-text-field[name="description"]');
  const completedInput = form.querySelector('#completed_at');
  const errorBox = document.getElementById('task-client-error');
  const errorText = document.getElementById('task-client-error-text');

  const getFieldValue = (el) => {
    if (!el) return '';
    const inner = el.shadowRoot?.querySelector('input, textarea');
    return String(inner?.value ?? el.value ?? '').trim();
  };

  form.addEventListener('formdata', (event) => {
    if (titleField) event.formData.set('title', getFieldValue(titleField));
    if (descField) event.formData.set('description', getFieldValue(descField));
  });

  form.addEventListener('submit', (event) => {
    const title = getFieldValue(titleField);
    const desc = getFieldValue(descField);
    const completed = String(completedInput?.value ?? '').trim();

    let message = '';
    if (title.length < 3) {
      message = 'Judul tugas minimal 3 karakter.';
      titleField?.setAttribute('error', '');
    } else {
      titleField?.removeAttribute('error');
    }

    if (!message && desc.length < 5) {
      message = 'Deskripsi pekerjaan minimal 5 karakter.';
      descField?.setAttribute('error', '');
    } else if (desc.length >= 5) {
      descField?.removeAttribute('error');
    }

    if (!message && completed === '') {
      message = 'Waktu selesai dikerjakan wajib diisi.';
    }

    if (message) {
      event.preventDefault();
      if (errorBox && errorText) {
        errorText.textContent = message;
        errorBox.hidden = false;
        errorBox.scrollIntoView({ block: 'nearest' });
      }
      return;
    }

    if (errorBox) errorBox.hidden = true;
    if (errorText) errorText.textContent = '';
  });
}

export function initFormLoadingAndExternalSubmit() {
  // Dialog and task form submit buttons trigger requestSubmit explicitly for reliable mobile submission.
  document.querySelectorAll('[data-submit-form]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const formId = btn.getAttribute('data-submit-form');
      const form = formId ? document.getElementById(formId) : null;
      if (!form) return;
      if (typeof form.requestSubmit === 'function') {
        form.requestSubmit();
      } else {
        form.submit();
      }
    });
  });

  document.querySelectorAll('form[data-loading-form]').forEach((form) => {
    form.addEventListener('submit', (event) => {
      if (event.defaultPrevented) return;
      const bar = form.querySelector('.form-loading-bar');
      const statusText = form.querySelector('.form-loading-status');
      if (bar) bar.hidden = false;
      if (statusText) statusText.hidden = false;
    });
  });
}

export function initSnackbar() {
  document.querySelectorAll('m-snackbar[data-flash-snackbar]').forEach((snackbar) => {
    if (typeof snackbar.show === 'function') {
      snackbar.show();
    }
  });
}
