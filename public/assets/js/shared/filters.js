const DEFAULT_OMIT = ['', null, undefined, 'all'];

export function createFilterStore({ basePath, schema }) {
  const keys = Object.keys(schema);

  const normalizeKey = (key, raw) => {
    const def = schema[key] || {};
    const fallback = def.default ?? '';
    if (raw === null || raw === undefined) return fallback;
    const val = typeof raw === 'string' ? raw.trim() : raw;
    return val === '' ? fallback : val;
  };

  const defaults = () => {
    const out = {};
    keys.forEach((key) => {
      out[key] = schema[key]?.default ?? '';
    });
    return out;
  };

  const readFromUrl = (url) => {
    const params = url instanceof URL ? url.searchParams : new URL(url, window.location.origin).searchParams;
    const out = {};
    keys.forEach((key) => {
      out[key] = normalizeKey(key, params.get(key));
    });
    return out;
  };

  const shouldOmit = (key, value) => {
    const def = schema[key] || {};
    const omit = def.omit ?? DEFAULT_OMIT;
    return omit.includes(value);
  };

  const toParams = (values = {}, extra = {}) => {
    const params = new URLSearchParams();
    keys.forEach((key) => {
      const value = normalizeKey(key, values[key]);
      if (!shouldOmit(key, value)) {
        params.set(key, String(value));
      }
    });
    Object.entries(extra).forEach(([k, v]) => {
      if (v !== null && v !== undefined && v !== '') {
        params.set(k, String(v));
      }
    });
    return params;
  };

  const buildUrl = (values = {}, extra = {}) => {
    const qs = toParams(values, extra).toString();
    return `${basePath}${qs ? `?${qs}` : ''}`;
  };

  const syncUrl = (values = {}, { push = false, extra = {} } = {}) => {
    const next = buildUrl(values, extra);
    const current = window.location.pathname + window.location.search;
    if (next === current) return false;
    if (push) window.history.pushState({}, '', next);
    else window.history.replaceState({}, '', next);
    return true;
  };

  const countActive = (values = {}, subset = keys) => subset.reduce((count, key) => {
    const val = normalizeKey(key, values[key]);
    const def = schema[key]?.default ?? '';
    return (!shouldOmit(key, val) && val !== def) ? count + 1 : count;
  }, 0);

  return { defaults, readFromUrl, toParams, buildUrl, syncUrl, countActive };
}

export function syncFilterChips(chipsEl, value) {
  if (!chipsEl) return;
  const val = value == null || value === '' ? 'all' : String(value);
  chipsEl.value = val;
  chipsEl.setAttribute('value', val);
  chipsEl.querySelectorAll('m-chip').forEach((chip) => {
    const selected = chip.getAttribute('value') === val;
    if ('selected' in chip) chip.selected = selected;
    chip.toggleAttribute('selected', selected);
  });
}

export function bindFilterChips(chipsEl, onChange) {
  if (!chipsEl) return;
  chipsEl.addEventListener('change', (event) => {
    const raw = event.detail?.value ?? chipsEl.value;
    const val = Array.isArray(raw) ? raw[0] : raw;
    onChange(String(val || 'all'));
  });
}

export function bindDebouncedSearch(inputEl, onChange, { delay = 300 } = {}) {
  let timer = null;
  const cancel = () => {
    if (timer !== null) {
      window.clearTimeout(timer);
      timer = null;
    }
  };
  if (inputEl) {
    inputEl.addEventListener('input', () => {
      cancel();
      timer = window.setTimeout(() => {
        timer = null;
        onChange(String(inputEl.value || '').trim());
      }, delay);
    });
  }
  const setValue = (value, { force = false } = {}) => {
    if (!inputEl) return;
    if (force) cancel();
    if (!force && document.activeElement === inputEl) return;
    inputEl.value = value == null ? '' : String(value);
  };
  return { setValue, cancel };
}

export function populateSelectOptions(selectEl, items = [], {
  emptyLabel = null,
  value = '',
  getValue = (item) => String(item.id),
  getLabel = (item) => item.name,
  fallbackPrefix = 'Siswa',
} = {}) {
  if (!selectEl) return;
  const current = value == null ? '' : String(value);
  const isMaterial = selectEl.tagName.toLowerCase() === 'm-select';
  const rows = Array.isArray(items) ? items : [];

  if (isMaterial) {
    if (emptyLabel !== null) {
      let emptyOpt = selectEl.querySelector('m-select-option[value=""]');
      if (!emptyOpt) {
        emptyOpt = document.createElement('m-select-option');
        emptyOpt.setAttribute('value', '');
        selectEl.prepend(emptyOpt);
      }
      emptyOpt.textContent = emptyLabel;
    }
    selectEl.querySelectorAll('m-select-option:not([value=""])').forEach((opt) => opt.remove());
    rows.forEach((item) => {
      const opt = document.createElement('m-select-option');
      opt.setAttribute('value', getValue(item));
      opt.textContent = getLabel(item);
      selectEl.appendChild(opt);
    });
    if (current && !rows.some((item) => getValue(item) === current)) {
      const opt = document.createElement('m-select-option');
      opt.setAttribute('value', current);
      opt.textContent = `${fallbackPrefix} #${current}`;
      selectEl.appendChild(opt);
    }
    selectEl.value = current;
  } else {
    const options = [];
    if (emptyLabel !== null) {
      options.push(new Option(emptyLabel, ''));
    }
    rows.forEach((item) => {
      options.push(new Option(getLabel(item), getValue(item)));
    });
    if (current && !rows.some((item) => getValue(item) === current)) {
      options.push(new Option(`${fallbackPrefix} #${current}`, current));
    }
    selectEl.replaceChildren(...options);
    selectEl.value = current;
  }
}

export function renderFilterPills(container, pills = [], {
  onReset = null,
  resetLabel = 'Reset Lanjutan',
  resetHref = null,
  resetAttr = 'data-reset-advanced',
} = {}) {
  if (!container) return;
  container.replaceChildren();
  const valid = pills.filter((text) => Boolean(text));
  if (!valid.length) {
    container.hidden = true;
    return;
  }
  valid.forEach((text) => {
    const pill = document.createElement('span');
    pill.className = 'active-filter-pill';
    pill.textContent = text;
    container.appendChild(pill);
  });
  if (onReset || resetHref) {
    const resetEl = document.createElement(resetHref ? 'a' : 'm-button');
    if (resetHref) {
      resetEl.className = 'btn-link btn-link--text';
      resetEl.setAttribute('href', resetHref);
    } else {
      resetEl.setAttribute('type', 'button');
      resetEl.setAttribute('variant', 'text');
    }
    if (resetAttr) resetEl.setAttribute(resetAttr, '');
    resetEl.textContent = resetLabel;
    if (onReset) {
      resetEl.addEventListener('click', (event) => {
        event.preventDefault();
        onReset();
      });
    }
    container.appendChild(resetEl);
  }
  container.hidden = false;
}

export function setupAdvancedFilterDialog(rootEl, {
  dialogSelector = '[data-filter-dialog]',
  formSelector = '[data-filter-form]',
  fields = { member: true, dateRange: true, month: false },
  headline = null,
  emptyMemberLabel = 'Semua Siswa',
  onApply,
  onReset = null,
} = {}) {
  const dialog = rootEl.querySelector(dialogSelector);
  const form = dialog?.querySelector(formSelector) || rootEl.querySelector(formSelector);
  if (!dialog || !form) return null;

  if (headline) dialog.setAttribute('headline', headline);

  const memberWrap = dialog.querySelector('[data-filter-field="member"]');
  const dateRangeWrap = dialog.querySelector('[data-filter-field="dateRange"]');
  const monthWrap = dialog.querySelector('[data-filter-field="month"]');
  const memberSelect = dialog.querySelector('[data-member-select]');
  const dateFromInput = form.elements?.date_from || dialog.querySelector('input[name="date_from"]');
  const dateToInput = form.elements?.date_to || dialog.querySelector('input[name="date_to"]');
  const monthInput = form.elements?.month || dialog.querySelector('input[name="month"]');
  const resetBtn = dialog.querySelector('[data-filter-reset]');
  const applyBtn = dialog.querySelector('[data-filter-apply]');

  if (memberWrap) memberWrap.hidden = !fields.member;
  if (dateRangeWrap) dateRangeWrap.hidden = !fields.dateRange;
  if (monthWrap) monthWrap.hidden = !fields.month;
  if (resetBtn) resetBtn.hidden = !onReset;

  const close = () => {
    if (typeof dialog.close === 'function') dialog.close();
    else dialog.removeAttribute('open');
  };

  dialog.querySelectorAll('[data-close-dialog]').forEach((btn) => btn.addEventListener('click', close));
  dialog.addEventListener('cancel', close);

  applyBtn?.addEventListener('click', () => {
    if (typeof form.requestSubmit === 'function') form.requestSubmit();
    else form.dispatchEvent(new Event('submit', { cancelable: true, bubbles: true }));
  });

  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (!form.reportValidity()) return;
    close();
    const values = {};
    if (fields.member && memberSelect) {
      values.user_id = String(memberSelect.value || '').trim() || null;
    }
    if (fields.dateRange) {
      if (dateFromInput) values.date_from = dateFromInput.value.trim() || null;
      if (dateToInput) values.date_to = dateToInput.value.trim() || null;
    }
    if (fields.month && monthInput) {
      values.month = monthInput.value.trim() || null;
    }
    if (onApply) await onApply(values);
  });

  resetBtn?.addEventListener('click', async () => {
    close();
    if (onReset) await onReset();
  });

  return (nextFilters = {}, { members = null, maxDate = null } = {}) => {
    if (fields.member && memberSelect && Array.isArray(members)) {
      populateSelectOptions(memberSelect, members, {
        emptyLabel: emptyMemberLabel,
        value: nextFilters.user_id || '',
      });
    } else if (fields.member && memberSelect) {
      memberSelect.value = nextFilters.user_id ? String(nextFilters.user_id) : '';
    }
    if (fields.dateRange) {
      if (dateFromInput) {
        dateFromInput.value = nextFilters.date_from || '';
        dateFromInput.max = maxDate || '';
      }
      if (dateToInput) {
        dateToInput.value = nextFilters.date_to || '';
        dateToInput.max = maxDate || '';
      }
    }
    if (fields.month && monthInput) {
      monthInput.value = nextFilters.month || '';
    }
    dialog.show();
  };
}
