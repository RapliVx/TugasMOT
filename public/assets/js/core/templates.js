const templateCache = new Map();
const pendingLoads = new Map();

export async function loadTemplate(relativePath) {
  let template = templateCache.get(relativePath);
  if (!template) {
    let promise = pendingLoads.get(relativePath);
    if (!promise) {
      promise = fetch(`/templates/${relativePath}`, {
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
  return Promise.allSettled(paths.map((path) => loadTemplate(path)));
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
