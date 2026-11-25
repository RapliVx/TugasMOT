const templateCache = new Map();

export async function loadTemplate(relativePath) {
  let template = templateCache.get(relativePath);
  if (!template) {
    const response = await fetch(`/templates/${relativePath}`, {
      headers: { Accept: 'text/html' },
    });
    if (!response.ok) {
      throw new Error(`Gagal memuat template ${relativePath} (${response.status})`);
    }
    const html = await response.text();
    template = document.createElement('template');
    template.innerHTML = html.trim();
    templateCache.set(relativePath, template);
  }
  return template.content.cloneNode(true);
}

export async function renderTemplate(relativePath, bindFn) {
  const fragment = await loadTemplate(relativePath);
  if (typeof bindFn === 'function') {
    bindFn(fragment);
  }
  return fragment;
}

export function ref(root, name) {
  return root.querySelector(`[data-ref="${name}"]`);
}

export function setMultilineText(el, text) {
  el.textContent = '';
  const lines = String(text ?? '').split(/\r?\n/);
  lines.forEach((line, index) => {
    if (index > 0) {
      el.appendChild(document.createElement('br'));
    }
    el.appendChild(document.createTextNode(line));
  });
}
