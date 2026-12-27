export function formatFileSize(bytes) {
  const value = Number(bytes || 0);
  if (!Number.isFinite(value) || value <= 0) return '0 B';
  if (value < 1024) return `${value} B`;
  if (value < 1024 * 1024) {
    return `${(value / 1024).toLocaleString('id-ID', { maximumFractionDigits: 1 })} KB`;
  }
  return `${(value / (1024 * 1024)).toLocaleString('id-ID', { maximumFractionDigits: 2 })} MB`;
}

export function initFileDropzone(root, { onChange, onClear } = {}) {
  if (!root) {
    return { sync() {}, clear() {}, setError() {} };
  }

  const input = root.querySelector('input[type="file"]');
  const idle = root.querySelector('[data-dropzone-idle]');
  const selected = root.querySelector('[data-dropzone-selected]');
  const nameEl = root.querySelector('[data-dropzone-name]');
  const sizeEl = root.querySelector('[data-dropzone-size]');
  const clearBtn = root.querySelector('[data-dropzone-clear]');

  const sync = () => {
    const file = input?.files?.[0] || null;
    const hasFile = Boolean(file);
    if (idle) idle.hidden = hasFile;
    if (selected) selected.hidden = !hasFile;
    if (clearBtn) clearBtn.hidden = !hasFile;
    if (nameEl) nameEl.textContent = file ? file.name : '';
    if (sizeEl) sizeEl.textContent = file ? formatFileSize(file.size) : '';
    root.classList.toggle('has-file', hasFile);
    return file;
  };

  const clear = ({ emit = false } = {}) => {
    if (input) input.value = '';
    sync();
    root.classList.remove('is-error');
    if (emit && typeof onClear === 'function') onClear();
  };

  const setError = (hasError) => {
    root.classList.toggle('is-error', Boolean(hasError));
  };

  if (input) {
    input.addEventListener('change', () => {
      const file = sync();
      if (typeof onChange === 'function') onChange(file);
    });
  }

  if (clearBtn) {
    clearBtn.addEventListener('click', (event) => {
      event.preventDefault();
      event.stopPropagation();
      clear({ emit: true });
    });
  }

  let dragDepth = 0;
  const prevent = (event) => {
    event.preventDefault();
    event.stopPropagation();
  };

  root.addEventListener('dragenter', (event) => {
    prevent(event);
    dragDepth += 1;
    root.classList.add('is-dragover');
  });

  root.addEventListener('dragover', (event) => {
    prevent(event);
    root.classList.add('is-dragover');
  });

  root.addEventListener('dragleave', (event) => {
    prevent(event);
    dragDepth = Math.max(0, dragDepth - 1);
    if (dragDepth === 0) root.classList.remove('is-dragover');
  });

  root.addEventListener('drop', (event) => {
    prevent(event);
    dragDepth = 0;
    root.classList.remove('is-dragover');
    const files = event.dataTransfer?.files;
    if (!input || !files || files.length === 0) return;
    try {
      const dt = new DataTransfer();
      dt.items.add(files[0]);
      input.files = dt.files;
    } catch {
      // Older browsers without writable FileList fall back to manual picker.
      return;
    }
    const file = sync();
    if (typeof onChange === 'function') onChange(file);
  });

  sync();
  return { sync, clear, setError };
}
