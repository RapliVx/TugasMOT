import 'material/styles/base';
import 'material/themes/ocean';
import 'material/elements/preupgrade.css';
import rippleCss from 'material/elements/css/ripple.css' with { type: 'text' };
import cardCss from 'material/elements/css/card.css' with { type: 'text' };
import 'material/elements/css';
import '../css/app.css';
import {
  registerStyles,
  defineButton,
  defineCard,
  defineChips,
  defineDialog,
  defineExtendedFab,
  defineIconButton,
  defineNavigationBar,
  defineProgress,
  defineRadios,
  defineSelect,
  defineSnackbar,
  defineTextField,
  defineTopAppBar,
} from 'material/elements';

// Shadow roots do not inherit document classes, so append Material Symbols rules
// to the shared ripple stylesheet adopted by every custom element.
const shadowIconCss = `
.material-symbols-outlined {
  font-family: 'Material Symbols Outlined';
  font-weight: normal;
  font-style: normal;
  font-size: 20px;
  line-height: 1;
  letter-spacing: normal;
  text-transform: none;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  white-space: nowrap;
  word-wrap: normal;
  direction: ltr;
  -webkit-font-smoothing: antialiased;
  text-rendering: optimizeLegibility;
  font-feature-settings: 'liga';
}
.mtrl-icon-button .material-symbols-outlined,
.mtrl-navigation-bar__icon .material-symbols-outlined,
.mtrl-extended-fab .material-symbols-outlined {
  font-size: 24px;
}
.mtrl-chip .material-symbols-outlined {
  font-size: 18px;
}
`;

const customCardCss = `
.mtrl-card {
  border-radius: var(--task-card-radius, var(--mtrl-sys-shape-corner-medium, 12px)) !important;
}
.mtrl-card__header {
  padding: 14px 16px 8px;
  gap: 12px;
}
.mtrl-card__header-text {
  min-width: 0;
  flex: 1 1 auto;
}
.mtrl-card__header-title {
  font-size: 15px !important;
  line-height: 20px !important;
  font-weight: 700 !important;
  white-space: normal !important;
  overflow: visible !important;
  text-overflow: clip !important;
  word-break: break-word;
}
.mtrl-card__header-subtitle {
  font-size: 12px !important;
  line-height: 16px !important;
  white-space: normal !important;
  word-break: break-word;
}
`;

registerStyles({
  ripple: `${rippleCss}\n${shadowIconCss}`,
  card: `${cardCss}\n${customCardCss}`,
});

defineTopAppBar();
defineNavigationBar();
defineButton();
defineIconButton();
defineExtendedFab();
defineCard();
defineChips();
defineDialog();
defineProgress();
defineRadios();
defineSelect();
defineSnackbar();
defineTextField();

function getThemeMode() {
  return document.documentElement.dataset.themeMode === 'dark' ? 'dark' : 'light';
}

function updateThemeControls(mode) {
  const isDark = mode === 'dark';
  const icon = isDark ? 'light_mode' : 'dark_mode';
  const label = isDark ? 'Beralih ke mode terang' : 'Beralih ke mode gelap';
  const iconMarkup = `<span class="material-symbols-outlined" aria-hidden="true">${icon}</span>`;

  document.querySelectorAll('[data-theme-toggle]').forEach((btn) => {
    if (btn.tagName.toLowerCase() === 'm-icon-button') {
      btn.setAttribute('icon', iconMarkup);
    }
    btn.setAttribute('aria-label', label);
    btn.setAttribute('aria-pressed', String(isDark));
  });
}

function initThemeToggle() {
  updateThemeControls(getThemeMode());

  document.querySelectorAll('[data-theme-toggle]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const next = getThemeMode() === 'dark' ? 'light' : 'dark';
      document.documentElement.dataset.themeMode = next;
      try {
        localStorage.setItem('tugasmot_theme_mode', next);
      } catch {
        // Ignore storage errors in restricted browsing contexts.
      }
      updateThemeControls(next);
    });
  });
}

let activeFilterController = null;

async function loadFilteredContent(href, pushState = true) {
  const container = document.querySelector('[data-tasks-content]');
  if (!container) {
    window.location.assign(href);
    return;
  }

  if (activeFilterController) {
    activeFilterController.abort();
  }
  activeFilterController = new AbortController();

  const targetUrl = new URL(href, window.location.origin);
  const currentUrl = new URL(window.location.href);

  if (pushState && targetUrl.pathname === currentUrl.pathname && targetUrl.search === currentUrl.search) {
    return;
  }

  container.classList.add('is-loading');

  try {
    const response = await fetch(targetUrl.href, {
      signal: activeFilterController.signal,
      headers: {
        'X-Requested-With': 'XMLHttpRequest',
      },
    });

    if (!response.ok) {
      throw new Error(`HTTP ${response.status}`);
    }

    const html = await response.text();
    const doc = new DOMParser().parseFromString(html, 'text/html');
    const newContainer = doc.querySelector('[data-tasks-content]');

    if (!newContainer) {
      window.location.assign(targetUrl.href);
      return;
    }

    const performUpdate = () => {
      // 1. Swap task list or empty state
      container.innerHTML = newContainer.innerHTML;

      // 2. Update status-strip or KPI grid
      const currentStrip = document.querySelector('.status-strip, .kpi-grid');
      const newStrip = doc.querySelector('.status-strip, .kpi-grid');
      if (currentStrip && newStrip) {
        currentStrip.innerHTML = newStrip.innerHTML;
      }

      // 3. Update filter chips active state and counters
      const currentChips = document.querySelector('m-chips[data-filter-chips]');
      const newChips = doc.querySelector('m-chips[data-filter-chips]');
      if (currentChips && newChips) {
        const targetValue = newChips.getAttribute('value') || newChips.value || 'all';
        currentChips.value = targetValue;
        currentChips.setAttribute('value', targetValue);

        newChips.querySelectorAll('m-chip').forEach((newChip) => {
          const val = newChip.getAttribute('value');
          const oldChip = currentChips.querySelector(`m-chip[value="${CSS.escape(val)}"]`);
          if (oldChip) {
            oldChip.textContent = newChip.textContent;
            const isSelected = val === targetValue;
            if ('selected' in oldChip) oldChip.selected = isSelected;
            if (isSelected) {
              oldChip.setAttribute('selected', '');
            } else {
              oldChip.removeAttribute('selected');
            }
          }
        });
      }

      // 4. Update active filter pills if present (admin monitor)
      const currentPills = document.querySelector('.active-filter-pills');
      const newPills = doc.querySelector('.active-filter-pills');
      if (currentPills && newPills) {
        currentPills.innerHTML = newPills.innerHTML;
      } else if (currentPills && !newPills) {
        currentPills.remove();
      }

      // 5. Update browser history
      if (pushState) {
        window.history.pushState({ href: targetUrl.href }, '', targetUrl.href);
      }
    };

    if (document.startViewTransition) {
      document.startViewTransition(performUpdate);
    } else {
      performUpdate();
    }
  } catch (err) {
    if (err.name === 'AbortError') {
      return;
    }
    console.error('Filter fetch error, fallback to page navigation:', err);
    window.location.assign(targetUrl.href);
  } finally {
    container.classList.remove('is-loading');
  }
}

function initFilterChips() {
  document.querySelectorAll('m-chips[data-filter-chips]').forEach((chipsEl) => {
    chipsEl.addEventListener('change', (event) => {
      const selectedValue = event.detail?.value ?? chipsEl.value;
      const value = Array.isArray(selectedValue) ? selectedValue[0] : selectedValue;
      const targetChip = value
        ? chipsEl.querySelector(`m-chip[value="${CSS.escape(String(value))}"]`)
        : chipsEl.querySelector('m-chip[value="all"]');

      const href = targetChip?.getAttribute('data-href');
      if (href) {
        loadFilteredContent(href);
      }
    });
  });

  // Direct click on filter chips
  document.addEventListener('click', (event) => {
    const chip = event.target.closest('m-chip[data-href]');
    if (!chip) return;
    const chipsEl = chip.closest('m-chips[data-filter-chips]');
    if (!chipsEl) return;
    const href = chip.getAttribute('data-href');
    if (href) {
      event.preventDefault();
      loadFilteredContent(href);
    }
  });

  // Direct click on status tiles
  document.addEventListener('click', (event) => {
    const tile = event.target.closest('.status-strip a[href]');
    if (!tile) return;
    if (!document.querySelector('[data-tasks-content]')) return;
    const href = tile.getAttribute('href');
    if (href) {
      event.preventDefault();
      loadFilteredContent(href);
    }
  });

  // Direct click on empty state reset or filter link
  document.addEventListener('click', (event) => {
    const link = event.target.closest('[data-tasks-content] .empty-state a[href]');
    if (!link) return;
    const href = link.getAttribute('href');
    if (href && (href.includes('/tasks') || href.includes('/admin/monitor'))) {
      event.preventDefault();
      loadFilteredContent(href);
    }
  });

  // Listen to popstate (browser back/forward button)
  window.addEventListener('popstate', () => {
    if (document.querySelector('[data-tasks-content]')) {
      loadFilteredContent(window.location.href, false);
    }
  });
}

function initFabNavigation() {
  document.querySelectorAll('[data-nav-href]').forEach((el) => {
    el.addEventListener('click', () => {
      const href = el.getAttribute('data-nav-href');
      if (href) window.location.assign(href);
    });
  });
}

function initDialogCloser(dialog) {
  dialog.querySelectorAll('[data-close-dialog]').forEach((btn) => {
    btn.addEventListener('click', () => {
      if (typeof dialog.close === 'function') dialog.close();
      else dialog.removeAttribute('open');
    });
  });
}

function initDeleteDialog() {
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
    titleEl.textContent = title;
    dialog.show();
  });
}

function initFilterDialog() {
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

function initVerifyDialog() {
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

function initTaskForm() {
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

function initFormLoadingAndExternalSubmit() {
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

function initSnackbar() {
  document.querySelectorAll('m-snackbar[data-flash-snackbar]').forEach((snackbar) => {
    if (typeof snackbar.show === 'function') {
      snackbar.show();
    }
  });
}

initThemeToggle();
initFilterChips();
initFabNavigation();
initDeleteDialog();
initFilterDialog();
initVerifyDialog();
initTaskForm();
initFormLoadingAndExternalSubmit();
initSnackbar();
