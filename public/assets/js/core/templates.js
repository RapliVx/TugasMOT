const templateCache = new Map();
const pendingLoads = new Map();

function templatePathFor(relativePath) {
  return relativePath.startsWith('modules/') ? relativePath : `templates/${relativePath}`;
}

function templateIdFor(relativePath) {
  return `tpl-${templatePathFor(relativePath).replace(/\.html$/i, '').replace(/[^a-zA-Z0-9]+/g, '-')}`;
}

function getInlineTemplate(relativePath) {
  const cached = templateCache.get(relativePath);
  if (cached) return cached;

  const inlineEl = document.getElementById(templateIdFor(relativePath));
  if (inlineEl && inlineEl.tagName === 'TEMPLATE') {
    templateCache.set(relativePath, inlineEl);
    return inlineEl;
  }

  return null;
}

export async function loadTemplate(relativePath) {
  let template = getInlineTemplate(relativePath);
  if (!template) {
    let promise = pendingLoads.get(relativePath);
    if (!promise) {
      promise = fetch(`/${templatePathFor(relativePath)}`, {
        headers: { Accept: 'text/html' },
      })
        .then(async (response) => {
          if (!response.ok) {
            throw new Error(`Gagal memuat template ${relativePath} (${response.status})`);
          }
          const html = await response.text();
          const tpl = document.createElement('template');
          tpl.innerHTML = html.trim();
          templateCache.set(relativePath, tpl);
          return tpl;
        })
        .finally(() => {
          pendingLoads.delete(relativePath);
        });
      pendingLoads.set(relativePath, promise);
    }
    template = await promise;
  }
  return template.content.cloneNode(true);
}

export function preloadTemplates(paths) {
  const missing = paths.filter((path) => !getInlineTemplate(path));
  if (missing.length === 0) return Promise.resolve([]);
  return Promise.allSettled(missing.map((path) => loadTemplate(path)));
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
